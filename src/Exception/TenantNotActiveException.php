<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Exception;

use KaririCode\Contract\Exception\PermissionDenied;
use KaririCode\Exception\ValidationException;
use KaririCode\Tenancy\Enum\TenantStatus;
use KaririCode\Tenancy\ValueObject\TenantId;

// ── Exception: TenantNotActiveException ──────────────────────────────
// The tenant exists but may not process requests (9203).
// ─────────────────────────────────────────────────────────────────────

/**
 * Reports a request for a tenant whose status is not active: suspended,
 * still provisioning or terminated. The identifier is well formed and the
 * tenant is known, but the caller may not use it now: the exception is a
 * PermissionDenied failure, so an edge that encodes failures by category
 * answers 403 (gRPC PERMISSION_DENIED), as TenantMiddleware does (ADR-012).
 * It also keeps the Validation family of ADR-008 until 5.0.0, so a
 * `catch (Validation)` written for 4.x keeps catching it; kariricode/
 * exception's Category reads PermissionDenied first.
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
 * References: ADR-008, ADR-012; KaririCode Specification ADR-001.
 *
 * @api
 */
final class TenantNotActiveException extends ValidationException implements TenancyException, PermissionDenied
{
    public static function forTenant(TenantId $id, TenantStatus $status): self
    {
        return new self(TenancyCode::TenantNotActive, 'Tenant ' . self::quote($id->value) . " cannot process requests: its status is {$status->value}.");
    }
}
