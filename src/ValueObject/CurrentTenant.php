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
 *     $storage->find(CurrentTenant::class)?->context; // the TenantContext, or null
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
