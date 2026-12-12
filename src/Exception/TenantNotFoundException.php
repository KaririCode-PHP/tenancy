<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Exception;

use KaririCode\Exception\NotFoundException;
use KaririCode\Tenancy\Enum\ResolutionStrategy;
use KaririCode\Tenancy\ValueObject\TenantId;

// ── Exception: TenantNotFoundException ───────────────────────────────
// The request names a tenant the application does not know (9202).
// ─────────────────────────────────────────────────────────────────────

/**
 * Reports a tenant the loader does not know, or a raw identifier (a
 * subdomain label, a path slug) the identifier mapper matches to no
 * tenant. TenantMiddleware answers 404, as an edge that maps families
 * does. The message names a tenant id, which is an identifier; a raw
 * identifier from the request is not repeated (ADR-008).
 *
 * Preconditions: built only through the named constructors.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     throw TenantNotFoundException::forId($tenantId);
 *
 * References: ADR-004; ADR-008.
 *
 * @api
 */
final class TenantNotFoundException extends NotFoundException implements TenancyException
{
    public static function forId(TenantId $id): self
    {
        return new self(TenancyCode::TenantNotFound, 'No tenant has the id ' . self::quote($id->value) . '.');
    }

    public static function forIdentifier(ResolutionStrategy $strategy): self
    {
        return new self(TenancyCode::TenantNotFound, "No tenant matches the {$strategy->value} identifier of the request.");
    }
}
