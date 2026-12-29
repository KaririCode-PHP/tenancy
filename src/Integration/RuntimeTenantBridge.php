<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Integration;

use KaririCode\Tenancy\Exception\TenantLifecycleException;
use KaririCode\Tenancy\Core\Registry\TenantRegistry;

// ── Bridge: RuntimeTenantBridge ──────────────────────────────────────
// Puts the registry back as it was before a request, for any worker loop.
// ─────────────────────────────────────────────────────────────────────

/**
 * Captures the tenant bound before a request and restores it after, for
 * a persistent worker (FrankenPHP, RoadRunner, Swoole, a queue loop). In a
 * normal worker nothing is bound before a request, so restore() releases
 * the tenant, which deactivates the hooks: tenant N never reaches request
 * N+1. It implements no runtime contract, so any loop can drive it;
 * RuntimeSandboxAdapter connects it to kariricode/runtime (ADR-001).
 *
 * Preconditions: restore() receives a snapshot this bridge captured.
 *
 * Thread-safety: immutable; called by the worker between requests.
 *
 * Side effects: restore() binds or releases the tenant in the registry.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Tenancy\Core\Registry\TenantRegistry;
 * use KaririCode\Tenancy\Integration\RuntimeTenantBridge;
 * use KaririCode\Tenancy\ValueObject\TenantContext;
 * use KaririCode\Tenancy\ValueObject\TenantId;
 *
 * $id = TenantId::fromString('0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e');
 * $acme = TenantContext::forTenant($id, 'Acme Corp', schemaName: 'tenant_acme');
 * $registry = new TenantRegistry();
 * $bridge = new RuntimeTenantBridge($registry);
 *
 * $before = $bridge->snapshot();
 * $registry->set($acme);
 * $bridge->restore($before);
 *
 * assert($registry->currentOrNull() === null);
 * ```
 *
 * References: ADR-001; ADR-005.
 *
 * @api
 */
final readonly class RuntimeTenantBridge
{
    public function __construct(private TenantRegistry $registry) {}

    public function snapshot(): TenantSnapshot
    {
        return new TenantSnapshot($this->registry->currentOrNull());
    }

    /**
     * Releases the tenant for an empty snapshot, binds the captured one
     * otherwise; calling it again changes nothing.
     *
     * @throws TenantLifecycleException 9211, 9212 when a hook fails
     */
    public function restore(TenantSnapshot $snapshot): void
    {
        if ($snapshot->context === null) {
            $this->registry->clear();

            return;
        }

        $this->registry->set($snapshot->context);
    }
}
