<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Exception;

use KaririCode\Exception\ValidationException;
use KaririCode\Tenancy\Enum\TenantStatus;
use KaririCode\Tenancy\ValueObject\TenantId;

// ── Exception: TenantNotActiveException ──────────────────────────────
// The tenant exists but may not process requests (9203).
// ─────────────────────────────────────────────────────────────────────

/**
 * Reports a request for a tenant whose status is not active: suspended,
 * still provisioning or terminated. The identifier is well formed and the
 * tenant is known, but its state rejects the request, so the exception is
 * a Validation failure: an edge that maps families answers 422, and
 * TenantMiddleware answers 403 (ADR-008).
 *
 * Preconditions: built only through the named constructor.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     throw TenantNotActiveException::forTenant($id, TenantStatus::Suspended);
 *
 * References: ADR-008.
 *
 * @api
 */
final class TenantNotActiveException extends ValidationException implements TenancyException
{
    public static function forTenant(TenantId $id, TenantStatus $status): self
    {
        return new self(TenancyCode::TenantNotActive, 'Tenant ' . self::quote($id->value) . " cannot process requests: its status is {$status->value}.");
    }
}
