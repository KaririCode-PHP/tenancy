<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Contract;

use KaririCode\Tenancy\ValueObject\TenantContext;
use KaririCode\Tenancy\ValueObject\TenantId;

// ── Contract: TenantLoader ───────────────────────────────────────────
// Reads a tenant from the application's tenant store.
// ─────────────────────────────────────────────────────────────────────

/**
 * The port of the application's tenant store: the context of a tenant id,
 * or null when no tenant has it, which ResolveTenant turns into
 * TenantNotFoundException (9202). The loader returns the context of the id
 * it was given; a context of another tenant is refused (9231).
 *
 * Preconditions: find() returns null rather than throwing for an unknown
 * id (Spec V4.3.3 E-036); the context it returns has the same id.
 *
 * Thread-safety: implementations are shared by every request, so they
 * keep no request state.
 *
 * Side effects: those of the store, typically one read per request; a
 * cache in front of it is the application's choice.
 *
 * Example:
 *
 *     final readonly class TenantStore implements TenantLoader
 *     {
 *         public function find(TenantId $id): ?TenantContext
 *         {
 *             $row = $this->rows->byId($id->value);
 *
 *             return $row === null ? null : TenantContext::forTenant($id, $row['name'], TenantStatus::from($row['status']));
 *         }
 *     }
 *
 * References: ADR-004; SPEC-001 §5; Spec V4.3.3 §9.3.
 *
 * @api
 */
interface TenantLoader
{
    public function find(TenantId $id): ?TenantContext;
}
