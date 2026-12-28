<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\ValueObject;

// ── ValueObject: CurrentTenant ───────────────────────────────────────
// The slot of the request's tenant in the ContextStorage.
// ─────────────────────────────────────────────────────────────────────

/**
 * Holds the tenant of the current request, coroutine or fiber, or none,
 * in the kariricode/contract ContextStorage. A slot holds an object of its
 * type and cannot be emptied alone, so releasing the tenant stores a
 * CurrentTenant without a context instead of clearing the storage, which
 * would also drop the identity and the trace other components keep there.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable; the ContextStorage keeps one per request,
 * coroutine or fiber.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Tenancy\ValueObject\CurrentTenant;
 * use KaririCode\Tenancy\ValueObject\TenantContext;
 * use KaririCode\Tenancy\ValueObject\TenantId;
 *
 * $id = TenantId::fromString('0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e');
 * $acme = TenantContext::forTenant($id, 'Acme Corp', schemaName: 'tenant_acme');
 *
 * assert((new CurrentTenant($acme))->context === $acme);
 * assert((new CurrentTenant())->context === null);   // the tenant was released
 * ```
 *
 * References: ADR-009; kariricode/contract ADR-005 (ContextStorage);
 * Spec V4.3.3 §12.
 *
 * @api
 */
final readonly class CurrentTenant
{
    public function __construct(public ?TenantContext $context = null) {}
}
