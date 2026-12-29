<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Core\Bootstrap;

use KaririCode\Tenancy\Contract\TenantIdentifierMapper;
use KaririCode\Tenancy\Contract\TenantLoader;
use KaririCode\Tenancy\Contract\TenantResolver;
use KaririCode\Tenancy\Enum\ResolutionStrategy;
use KaririCode\Tenancy\Exception\TenantLifecycleException;
use KaririCode\Tenancy\Exception\TenantLoaderException;
use KaririCode\Tenancy\Exception\TenantNotActiveException;
use KaririCode\Tenancy\Exception\TenantNotFoundException;
use KaririCode\Tenancy\Exception\TenantResolutionException;
use KaririCode\Tenancy\Core\Registry\TenantRegistry;
use KaririCode\Tenancy\ValueObject\TenantContext;
use KaririCode\Tenancy\ValueObject\TenantId;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

// ── Bootstrap: ResolveTenant ─────────────────────────────────────────
// Identifies, loads, checks and binds the tenant of a request.
// ─────────────────────────────────────────────────────────────────────

/**
 * Turns a request into a bound tenant, in five steps:
 *
 *   1. the resolver chain finds a raw identifier (9201 when none does);
 *   2. the identifier becomes a TenantId: through the identifier mapper
 *      when there is one (9202 when it matches no tenant), otherwise as a
 *      canonical UUID (9200);
 *   3. the loader reads the tenant (9202 when it does not exist);
 *   4. the context must be the one asked for (9231) and active (9203);
 *   5. TenantRegistry::set() binds it and activates the hooks (9211,
 *      9212).
 *
 * A step that fails binds nothing. A tenant that an earlier request left
 * bound is released only in step 5, so release it after each request
 * (ADR-001). Identifying the tenant does not authorize the caller: the
 * application checks that the authenticated principal belongs to the tenant
 * (SPEC-001 §9.3).
 *
 * Preconditions: the loader returns the context of the id it receives.
 *
 * Thread-safety: immutable and shared; per-request state lives in the
 * registry's ContextStorage.
 *
 * Side effects: binds the tenant in the registry and logs it at info
 * level.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Factory\HttpFactory;
 * use KaririCode\Tenancy\Contract\TenantLoader;
 * use KaririCode\Tenancy\Core\Bootstrap\ResolveTenant;
 * use KaririCode\Tenancy\Core\Registry\TenantRegistry;
 * use KaririCode\Tenancy\Core\Resolver\HeaderTenantResolver;
 * use KaririCode\Tenancy\ValueObject\TenantContext;
 * use KaririCode\Tenancy\ValueObject\TenantId;
 *
 * $loader = new class implements TenantLoader {
 *     public function find(TenantId $id): TenantContext
 *     {
 *         return TenantContext::forTenant($id, 'Acme Corp');
 *     }
 * };
 * $registry = new TenantRegistry();
 * $resolveTenant = new ResolveTenant(new HeaderTenantResolver(), $registry, $loader);
 * $request = (new HttpFactory())->createServerRequest('GET', 'https://api.example.com/invoices')
 *     ->withHeader('X-Tenant-ID', '0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e');
 *
 * $context = $resolveTenant->bootstrap($request);
 *
 * assert($context->name === 'Acme Corp' && $registry->current() === $context);
 * ```
 *
 * References: ADR-002; ADR-004; SPEC-001 §5.
 *
 * @api
 */
final readonly class ResolveTenant
{
    /** Whether somebody reads the log; the entry of each request is not built for nobody. */
    private bool $isLogged;

    public function __construct(
        private TenantResolver $resolver,
        private TenantRegistry $registry,
        private TenantLoader $loader,
        private ?TenantIdentifierMapper $identifierMapper = null,
        private LoggerInterface $logger = new NullLogger(),
    ) {
        $this->isLogged = $logger::class !== NullLogger::class;
    }

    /**
     * @throws TenantResolutionException 9200, 9201
     * @throws TenantNotFoundException 9202
     * @throws TenantNotActiveException 9203
     * @throws TenantLoaderException 9231
     * @throws TenantLifecycleException 9211, 9212
     */
    public function bootstrap(ServerRequestInterface $request): TenantContext
    {
        $result = $this->resolver->resolve($request);
        $raw = $result->rawTenantId ?? throw TenantResolutionException::notResolved($result->trace);
        $id = $this->tenantId($raw, $result->strategy);
        $context = $this->loader->find($id) ?? throw TenantNotFoundException::forId($id);

        if (!$context->id->equals($id)) {
            throw TenantLoaderException::contextMismatch(resolved: $id, loaded: $context->id);
        }

        if (!$context->isActive()) {
            throw TenantNotActiveException::forTenant($id, $context->status);
        }

        $this->registry->set($context);

        if ($this->isLogged) {
            $this->logger->info('Tenant bound', ['tenant_id' => $id->value, 'tenant_name' => $context->name, 'strategy' => $result->strategy->value]);
        }

        return $context;
    }

    private function tenantId(string $raw, ResolutionStrategy $strategy): TenantId
    {
        return $this->identifierMapper === null
            ? TenantId::fromString($raw)
            : $this->identifierMapper->find($raw, $strategy) ?? throw TenantNotFoundException::forIdentifier($strategy);
    }
}
