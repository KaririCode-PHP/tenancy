<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Exception;

use KaririCode\Exception\NotFoundException;
use KaririCode\Exception\ErrorCode;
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
    /** The id no tenant has, when the request named one. */
    public private(set) ?TenantId $tenantId = null;

    /** The resolver whose identifier no tenant matches, when a mapper translated it. */
    public private(set) ?ResolutionStrategy $strategy = null;

    /**
     * @deprecated 5.1.0 Private in 6.0.0: build it through its named constructors (Specification 4.8.1 §8.4; ADR-013).
     */
    public function __construct(ErrorCode $errorCode, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $errorCode, message: $message, previous: $previous);
    }

    public static function forId(TenantId $id): self
    {
        $missing = new self(TenancyCode::TenantNotFound, 'No tenant has the id ' . self::quote($id->value) . '.');
        $missing->tenantId = $id;

        return $missing;
    }

    public static function forIdentifier(ResolutionStrategy $strategy): self
    {
        $missing = new self(TenancyCode::TenantNotFound, "No tenant matches the {$strategy->value} identifier of the request.");
        $missing->strategy = $strategy;

        return $missing;
    }
}
