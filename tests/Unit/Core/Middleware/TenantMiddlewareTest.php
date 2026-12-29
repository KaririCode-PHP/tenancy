<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Unit\Core\Middleware;

use ArrayObject;
use KaririCode\Http\Core\Factory\HttpFactory;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Tenancy\Contract\TenantLoader;
use KaririCode\Tenancy\Core\Bootstrap\ResolveTenant;
use KaririCode\Tenancy\Core\Middleware\TenantMiddleware;
use KaririCode\Tenancy\Core\Registry\TenantRegistry;
use KaririCode\Tenancy\Core\Resolver\HeaderTenantResolver;
use KaririCode\Tenancy\Enum\TenantStatus;
use KaririCode\Tenancy\Tests\Support\MapLoader;
use KaririCode\Tenancy\Tests\Support\RecordingHandler;
use KaririCode\Tenancy\Tests\Support\RecordingHook;
use KaririCode\Tenancy\Tests\Support\RecordingLogger;
use KaririCode\Tenancy\Tests\Support\Tenants;
use KaririCode\Tenancy\ValueObject\TenantContext;
use KaririCode\Tenancy\ValueObject\TenantId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LogLevel;
use RuntimeException;

final class TenantMiddlewareTest extends TestCase
{
    private TenantRegistry $registry;

    private RecordingLogger $logger;

    protected function setUp(): void
    {
        $this->registry = new TenantRegistry();
        $this->logger = new RecordingLogger();
    }

    #[Test]
    public function theHandlerRunsWithTheTenantBound(): void
    {
        $handler = new RecordingHandler($this->registry);

        $response = $this->middleware()->process(self::request(Tenants::ACME), $handler);

        self::assertSame(204, $response->getStatusCode());
        self::assertSame(1, $handler->calls);
        self::assertSame('Acme', $handler->tenant?->name);
        self::assertSame([], $this->logger->entries);
    }

    /** The response may stream after the middleware returns; the sandbox releases the tenant after it. */
    #[Test]
    public function theTenantStaysBoundWhenTheHandlerReturns(): void
    {
        $this->middleware()->process(self::request(Tenants::ACME), new RecordingHandler());

        self::assertSame('Acme', $this->registry->current()->name);
    }

    /** @return iterable<string, array{ServerRequest, int, string, string, string}> */
    public static function rejections(): iterable
    {
        yield 'no tenant in the request' => [new ServerRequest('GET', '/'), 400, 'Bad Request', 'The tenant could not be identified from the request.', 'TN_9201'];
        yield 'not a tenant id' => [self::request('sk_live_secret'), 400, 'Bad Request', 'The tenant could not be identified from the request.', 'TN_9200'];
        yield 'unknown tenant' => [self::request(Tenants::INITECH), 404, 'Not Found', 'The tenant was not found.', 'TN_9202'];
        yield 'suspended tenant' => [self::request(Tenants::GLOBEX), 403, 'Forbidden', 'The tenant is not active.', 'TN_9203'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('rejections')]
    public function aRequestWhoseTenantCannotBeBoundIsAnsweredWithAProblemDocument(ServerRequest $request, int $status, string $title, string $detail, string $code): void
    {
        $handler = new RecordingHandler();

        $response = $this->middleware()->process($request, $handler);

        self::assertSame(0, $handler->calls);
        self::assertProblem($response, $status, $title, $detail, $code);
        self::assertSame(['Tenant request rejected'], $this->logger->messages(LogLevel::WARNING));
        self::assertSame($code, $this->logger->entries[0]['context']['code']);
        self::assertSame($status, $this->logger->entries[0]['context']['status']);
        self::assertNull($this->registry->currentOrNull());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aHookFailureIsAnsweredWith500AndLoggedAsAnError(): void
    {
        $registry = new TenantRegistry(hooks: [new RecordingHook('db', new ArrayObject(), failOnActivation: true)]);
        $middleware = new TenantMiddleware(new ResolveTenant(new HeaderTenantResolver(), $registry, new MapLoader(Tenants::acme())), new HttpFactory(), $this->logger);

        $response = $middleware->process(self::request(Tenants::ACME), new RecordingHandler());

        self::assertProblem($response, 500, 'Internal Server Error', 'The request could not be processed.', 'TN_9211');
        self::assertSame(['Tenant request rejected'], $this->logger->messages(LogLevel::ERROR));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aLoaderMismatchIsAnsweredWith500(): void
    {
        $loader = new class implements TenantLoader {
            public function find(TenantId $id): TenantContext
            {
                return Tenants::globex();
            }
        };
        $middleware = new TenantMiddleware(new ResolveTenant(new HeaderTenantResolver(), $this->registry, $loader), new HttpFactory(), $this->logger);

        self::assertProblem($middleware->process(self::request(Tenants::ACME), new RecordingHandler()), 500, 'Internal Server Error', 'The request could not be processed.', 'TN_9231');
    }

    /** The loader builds the context, so a schema name that the context refuses fails inside the request. */
    #[Test]
    #[Group('fail-closed')]
    public function aContextThatTheLoaderCannotBuildIsAnsweredWith500(): void
    {
        $loader = new class implements TenantLoader {
            public function find(TenantId $id): TenantContext
            {
                return TenantContext::forTenant($id, 'Acme', schemaName: '$user');
            }
        };
        $handler = new RecordingHandler();
        $middleware = new TenantMiddleware(new ResolveTenant(new HeaderTenantResolver(), $this->registry, $loader), new HttpFactory(), $this->logger);

        self::assertProblem($middleware->process(self::request(Tenants::ACME), $handler), 500, 'Internal Server Error', 'The request could not be processed.', 'TN_9222');
        self::assertSame(0, $handler->calls);
        self::assertSame(['Tenant request rejected'], $this->logger->messages(LogLevel::ERROR));
        self::assertNull($this->registry->currentOrNull());
    }

    /** OWASP ASVS 5.0 V16.5.1, CWE-209: details go to the log, never to the client. */
    #[Test]
    #[Group('fail-closed')]
    public function theBodyNeverCarriesTheExceptionDetails(): void
    {
        $response = $this->middleware()->process(self::request(Tenants::INITECH), new RecordingHandler());
        $exception = $this->logger->entries[0]['context']['exception'];

        self::assertInstanceOf(\Throwable::class, $exception);
        self::assertStringContainsString(Tenants::INITECH, $exception->getMessage());
        self::assertStringNotContainsString(Tenants::INITECH, (string) $response->getBody());
    }

    #[Test]
    public function otherFailuresReachTheApplicationsErrorHandler(): void
    {
        $loader = new class implements TenantLoader {
            public function find(TenantId $id): ?TenantContext
            {
                throw new RuntimeException('tenant store unreachable');
            }
        };
        $middleware = new TenantMiddleware(new ResolveTenant(new HeaderTenantResolver(), $this->registry, $loader), new HttpFactory());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('tenant store unreachable');

        $middleware->process(self::request(Tenants::ACME), new RecordingHandler());
    }

    private function middleware(): TenantMiddleware
    {
        $loader = new MapLoader(Tenants::acme(), TenantContext::forTenant(Tenants::id(Tenants::GLOBEX), 'Globex', TenantStatus::Suspended));

        return new TenantMiddleware(new ResolveTenant(new HeaderTenantResolver(), $this->registry, $loader), new HttpFactory(), $this->logger);
    }

    private static function request(string $tenant): ServerRequest
    {
        return new ServerRequest('GET', '/', ['X-Tenant-ID' => $tenant]);
    }

    private static function assertProblem(ResponseInterface $response, int $status, string $title, string $detail, string $code): void
    {
        self::assertSame($status, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->getHeaderLine('Content-Type'));
        self::assertSame(
            ['type' => 'about:blank', 'title' => $title, 'status' => $status, 'detail' => $detail, 'code' => $code],
            json_decode((string) $response->getBody(), true, 4, JSON_THROW_ON_ERROR),
        );
    }
}
