<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Core\Middleware;

use KaririCode\Tenancy\Core\Bootstrap\ResolveTenant;
use KaririCode\Tenancy\Exception\TenancyCode;
use KaririCode\Tenancy\Exception\TenancyException;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Psr\Log\NullLogger;

// ── Middleware: TenantMiddleware ─────────────────────────────────────
// Binds the tenant of each request before the handler runs.
// ─────────────────────────────────────────────────────────────────────

/**
 * Runs ResolveTenant for every request and hands the request on only once
 * a tenant is bound. A request whose tenant cannot be bound is answered
 * here with an RFC 9457 problem document:
 *
 *   9200, 9201  400  The tenant could not be identified from the request.
 *   9202        404  The tenant was not found.
 *   9203        403  The tenant is not active.
 *   any other   500  The request could not be processed.
 *
 * The document carries the status, a fixed title and detail, and the code
 * (`TN_9201`); the exception, with its resolver trace and tenant id, goes
 * to the PSR-3 log only (OWASP ASVS 5.0 V16.5.1, CWE-209). The tenant is
 * not released when the handler returns, because a streamed response body
 * may still read through the bridges; the worker sandbox releases it after
 * the response (ADR-001).
 *
 * Preconditions: other exceptions (a loader that cannot reach the tenant
 * store) propagate to the application's error handler.
 *
 * Thread-safety: immutable and shared.
 *
 * Side effects: binds the tenant (through ResolveTenant); logs each
 * rejection, at warning level for 4xx and error level for 500.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Factory\HttpFactory;
 * use KaririCode\Tenancy\Contract\TenantLoader;
 * use KaririCode\Tenancy\Core\Bootstrap\ResolveTenant;
 * use KaririCode\Tenancy\Core\Middleware\TenantMiddleware;
 * use KaririCode\Tenancy\Core\Registry\TenantRegistry;
 * use KaririCode\Tenancy\Core\Resolver\HeaderTenantResolver;
 * use KaririCode\Tenancy\ValueObject\TenantContext;
 * use KaririCode\Tenancy\ValueObject\TenantId;
 * use Psr\Http\Message\ResponseInterface;
 * use Psr\Http\Message\ServerRequestInterface;
 * use Psr\Http\Server\RequestHandlerInterface;
 *
 * $loader = new class implements TenantLoader {
 *     public function find(TenantId $id): TenantContext
 *     {
 *         return TenantContext::forTenant($id, 'Acme Corp');
 *     }
 * };
 * $factory = new HttpFactory();
 * $resolveTenant = new ResolveTenant(new HeaderTenantResolver(), new TenantRegistry(), $loader);
 * $middleware = new TenantMiddleware($resolveTenant, $factory);
 * $handler = new class implements RequestHandlerInterface {
 *     public function handle(ServerRequestInterface $request): ResponseInterface
 *     {
 *         return (new HttpFactory())->createResponse(200);
 *     }
 * };
 * $request = (new HttpFactory())->createServerRequest('GET', 'https://api.example.com/invoices');
 *
 * assert($middleware->process($request, $handler)->getStatusCode() === 400);
 * $identified = $request->withHeader('X-Tenant-ID', '0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e');
 * assert($middleware->process($identified, $handler)->getStatusCode() === 200);
 * ```
 *
 * References: ADR-008; SPEC-001 §4.1; PSR-15; RFC 9457.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9457
 *
 * @api
 */
final readonly class TenantMiddleware implements MiddlewareInterface
{
    public function __construct(
        private ResolveTenant $resolveTenant,
        private ResponseFactoryInterface $responseFactory,
        private LoggerInterface $logger = new NullLogger(),
    ) {}

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        try {
            $this->resolveTenant->bootstrap($request);
        } catch (TenancyException $error) {
            return $this->reject($error);
        }

        return $handler->handle($request);
    }

    private function reject(TenancyException $error): ResponseInterface
    {
        [$status, $title, $detail] = match ($error->errorCode) {
            TenancyCode::InvalidTenantId, TenancyCode::TenantNotResolved => [400, 'Bad Request', 'The tenant could not be identified from the request.'],
            TenancyCode::TenantNotFound => [404, 'Not Found', 'The tenant was not found.'],
            TenancyCode::TenantNotActive => [403, 'Forbidden', 'The tenant is not active.'],
            default => [500, 'Internal Server Error', 'The request could not be processed.'],
        };
        $code = $error->errorCode::prefix() . '_' . $error->errorCode->value;

        // By position: PSR-3 fixes the order of the parameters, and a logger may name them in its own way
        $this->logger->log(...[
            $status === 500 ? LogLevel::ERROR : LogLevel::WARNING,
            'Tenant request rejected',
            ['code' => $code, 'status' => $status, 'exception' => $error],
        ]);

        $response = $this->responseFactory->createResponse($status)->withHeader('Content-Type', 'application/problem+json');
        $response->getBody()->write(json_encode(
            ['type' => 'about:blank', 'title' => $title, 'status' => $status, 'detail' => $detail, 'code' => $code],
            JSON_THROW_ON_ERROR,
        ));

        return $response;
    }
}
