<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Unit\Core\Bootstrap;

use ArrayObject;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Tenancy\Contract\TenantLoader;
use KaririCode\Tenancy\Core\Bootstrap\ResolveTenant;
use KaririCode\Tenancy\Core\Registry\TenantRegistry;
use KaririCode\Tenancy\Core\Resolver\ChainTenantResolver;
use KaririCode\Tenancy\Core\Resolver\HeaderTenantResolver;
use KaririCode\Tenancy\Core\Resolver\SubdomainTenantResolver;
use KaririCode\Tenancy\Enum\ResolutionStrategy;
use KaririCode\Tenancy\Enum\TenantStatus;
use KaririCode\Tenancy\Exception\TenancyCode;
use KaririCode\Tenancy\Exception\TenancyException;
use KaririCode\Tenancy\Exception\TenantLifecycleException;
use KaririCode\Tenancy\Exception\TenantResolutionException;
use KaririCode\Tenancy\Tests\Support\ExtendedNullLogger;
use KaririCode\Tenancy\Tests\Support\MapIdentifierMapper;
use KaririCode\Tenancy\Tests\Support\MapLoader;
use KaririCode\Tenancy\Tests\Support\RecordingHook;
use KaririCode\Tenancy\Tests\Support\RecordingLogger;
use KaririCode\Tenancy\Tests\Support\Tenants;
use KaririCode\Tenancy\ValueObject\TenantContext;
use KaririCode\Tenancy\ValueObject\TenantId;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

final class ResolveTenantTest extends TestCase
{
    private TenantRegistry $registry;

    protected function setUp(): void
    {
        $this->registry = new TenantRegistry();
    }

    #[Test]
    public function aKnownActiveTenantIsBoundAndReturned(): void
    {
        $context = $this->byHeader()->bootstrap(self::withHeader(Tenants::ACME));

        self::assertSame('Acme', $context->name);
        self::assertSame($context, $this->registry->current());
    }

    #[Test]
    public function theBindingIsLoggedWithTheTenantAndTheStrategy(): void
    {
        $logger = new RecordingLogger();
        $resolveTenant = new ResolveTenant(new HeaderTenantResolver(), $this->registry, new MapLoader(Tenants::acme()), logger: $logger);

        $resolveTenant->bootstrap(self::withHeader(Tenants::ACME));

        self::assertSame(['Tenant bound'], $logger->messages(LogLevel::INFO));
        self::assertSame(['tenant_id' => Tenants::ACME, 'tenant_name' => 'Acme', 'strategy' => 'header'], $logger->entries[0]['context']);
    }

    #[Test]
    public function aLoggerThatExtendsNullLoggerGetsTheEntries(): void
    {
        $logger = new ExtendedNullLogger();
        $resolveTenant = new ResolveTenant(new ChainTenantResolver([new HeaderTenantResolver()], $logger), $this->registry, new MapLoader(Tenants::acme()), logger: $logger);

        $resolveTenant->bootstrap(self::withHeader(Tenants::ACME));

        self::assertSame(['A resolver identified the tenant', 'Tenant bound'], $logger->messages);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRequestThatNamesNoTenantIsRefused(): void
    {
        $error = $this->failure(fn() => $this->byHeader()->bootstrap(new ServerRequest('GET', '/')));

        self::assertSame(TenancyCode::TenantNotResolved, $error->errorCode);
        self::assertSame('[TN_9201] No resolver identified a tenant.', $error->getMessage());
        self::assertInstanceOf(TenantResolutionException::class, $error);
        self::assertSame('header X-Tenant-ID absent', $error->trace);
        self::assertNull($this->registry->currentOrNull());
    }

    #[Test]
    #[Group('fail-closed')]
    public function withoutAMapperTheRawValueMustBeACanonicalUuid(): void
    {
        $error = $this->failure(fn() => $this->byHeader()->bootstrap(self::withHeader('acme')));

        self::assertSame(TenancyCode::InvalidTenantId, $error->errorCode);
        self::assertNull($this->registry->currentOrNull());
    }

    #[Test]
    public function theMapperTranslatesASlug(): void
    {
        $mapper = new MapIdentifierMapper(['acme' => Tenants::ACME]);
        $resolveTenant = new ResolveTenant(new SubdomainTenantResolver(), $this->registry, new MapLoader(Tenants::acme()), $mapper);

        $context = $resolveTenant->bootstrap(new ServerRequest('GET', 'https://acme.example.com/'));

        self::assertSame('Acme', $context->name);
        self::assertSame([['acme', ResolutionStrategy::Subdomain]], $mapper->asked);
    }

    #[Test]
    public function theMapperDecidesForEveryStrategy(): void
    {
        $mapper = new MapIdentifierMapper(['ACME-HQ' => Tenants::ACME]);
        $resolveTenant = new ResolveTenant(new HeaderTenantResolver(), $this->registry, new MapLoader(Tenants::acme()), $mapper);

        self::assertSame('Acme', $resolveTenant->bootstrap(self::withHeader('ACME-HQ'))->name);
        self::assertSame([['ACME-HQ', ResolutionStrategy::Header]], $mapper->asked);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aSlugTheMapperDoesNotKnowIsNotFound(): void
    {
        $resolveTenant = new ResolveTenant(new SubdomainTenantResolver(), $this->registry, new MapLoader(Tenants::acme()), new MapIdentifierMapper([]));

        $error = $this->failure(static fn() => $resolveTenant->bootstrap(new ServerRequest('GET', 'https://globex.example.com/')));

        self::assertSame(TenancyCode::TenantNotFound, $error->errorCode);
        self::assertSame('[TN_9202] No tenant matches the subdomain identifier of the request.', $error->getMessage());
        self::assertNull($this->registry->currentOrNull());
    }

    #[Test]
    #[Group('fail-closed')]
    public function anIdTheLoaderDoesNotKnowIsNotFound(): void
    {
        $error = $this->failure(fn() => $this->byHeader()->bootstrap(self::withHeader(Tenants::INITECH)));

        self::assertSame(TenancyCode::TenantNotFound, $error->errorCode);
        self::assertSame('[TN_9202] No tenant has the id "' . Tenants::INITECH . '".', $error->getMessage());
        self::assertNull($this->registry->currentOrNull());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aLoaderThatReturnsAnotherTenantIsNeverBound(): void
    {
        $loader = new class implements TenantLoader {
            public function find(TenantId $id): TenantContext
            {
                return Tenants::globex();
            }
        };
        $resolveTenant = new ResolveTenant(new HeaderTenantResolver(), $this->registry, $loader);

        $error = $this->failure(static fn() => $resolveTenant->bootstrap(self::withHeader(Tenants::ACME)));

        self::assertSame(TenancyCode::LoaderContextMismatch, $error->errorCode);
        self::assertNull($this->registry->currentOrNull());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aTenantThatIsNotActiveIsNotBound(): void
    {
        foreach ([TenantStatus::Suspended, TenantStatus::Provisioning, TenantStatus::Terminated] as $status) {
            $resolveTenant = new ResolveTenant(new HeaderTenantResolver(), $this->registry, new MapLoader(Tenants::acme($status)));

            $error = $this->failure(static fn() => $resolveTenant->bootstrap(self::withHeader(Tenants::ACME)));

            self::assertSame(TenancyCode::TenantNotActive, $error->errorCode, $status->value);
            self::assertStringEndsWith("its status is {$status->value}.", $error->getMessage());
            self::assertNull($this->registry->currentOrNull());
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aHookThatFailsLeavesNothingBound(): void
    {
        $registry = new TenantRegistry(hooks: [new RecordingHook('db', new ArrayObject(), failOnActivation: true)]);
        $resolveTenant = new ResolveTenant(new HeaderTenantResolver(), $registry, new MapLoader(Tenants::acme()));

        $error = $this->failure(static fn() => $resolveTenant->bootstrap(self::withHeader(Tenants::ACME)));

        self::assertInstanceOf(TenantLifecycleException::class, $error);
        self::assertSame(TenancyCode::HookActivationFailed, $error->errorCode);
        self::assertNull($registry->currentOrNull());
    }

    #[Test]
    public function aChainCanMixUuidsAndSlugsThroughTheMapper(): void
    {
        $mapper = new MapIdentifierMapper(['globex' => Tenants::GLOBEX, Tenants::ACME => Tenants::ACME]);
        $chain = new ChainTenantResolver([new HeaderTenantResolver(), new SubdomainTenantResolver()]);
        $resolveTenant = new ResolveTenant($chain, $this->registry, new MapLoader(Tenants::acme(), Tenants::globex()), $mapper);

        self::assertSame('Acme', $resolveTenant->bootstrap(new ServerRequest('GET', 'https://globex.example.com/', ['X-Tenant-ID' => Tenants::ACME]))->name);
        self::assertSame('Globex', $resolveTenant->bootstrap(new ServerRequest('GET', 'https://globex.example.com/'))->name);
    }

    private function byHeader(): ResolveTenant
    {
        return new ResolveTenant(new HeaderTenantResolver(), $this->registry, new MapLoader(Tenants::acme(), Tenants::globex()));
    }

    private static function withHeader(string $value): ServerRequest
    {
        return new ServerRequest('GET', '/', ['X-Tenant-ID' => $value]);
    }

    /** @param callable(): mixed $bootstrap */
    private function failure(callable $bootstrap): TenancyException
    {
        try {
            $bootstrap();
        } catch (TenancyException $error) {
            return $error;
        }

        self::fail('nothing was thrown');
    }
}
