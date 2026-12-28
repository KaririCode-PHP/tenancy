<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Integration;

use KaririCode\Tenancy\ValueObject\TenantContext;

// ── Bridge: TenantSnapshot ───────────────────────────────────────────
// The tenant bound before a request, kept to be restored after it.
// ─────────────────────────────────────────────────────────────────────

/**
 * Holds what RuntimeTenantBridge::snapshot() captured: the tenant bound
 * when a request began, which is none in a normal worker. It mirrors
 * kariricode/runtime's SandboxSnapshot without depending on that package.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Tenancy\Core\Registry\TenantRegistry;
 * use KaririCode\Tenancy\Integration\RuntimeTenantBridge;
 * use KaririCode\Tenancy\Integration\TenantSnapshot;
 * use KaririCode\Tenancy\ValueObject\TenantContext;
 * use KaririCode\Tenancy\ValueObject\TenantId;
 *
 * $id = TenantId::fromString('0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e');
 * $acme = TenantContext::forTenant($id, 'Acme Corp', schemaName: 'tenant_acme');
 * $registry = new TenantRegistry();
 * $registry->set($acme);
 *
 * (new RuntimeTenantBridge($registry))->restore(new TenantSnapshot(null));
 *
 * assert(!$registry->hasContext());
 * ```
 *
 * References: ADR-001.
 *
 * @api
 */
final readonly class TenantSnapshot
{
    public function __construct(public ?TenantContext $context) {}
}
