<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Exception;

use KaririCode\Exception\ProtocolException;

// ── Exception: TenantResolutionException ─────────────────────────────
// The request does not identify a tenant (codes 9200–9201).
// ─────────────────────────────────────────────────────────────────────

/**
 * Reports a request that names no tenant, or names one in a form that is
 * not an identifier: no resolver of the chain found a header, claim,
 * subdomain or path segment (9201), or the raw value is not a canonical
 * UUID and no identifier mapper translates it (9200). TenantMiddleware
 * answers 400; an edge that maps families answers the same.
 *
 * Messages never repeat what the request carried: a client that sends a
 * credential in the tenant header by mistake must not find it in the
 * logs. The resolution trace names the resolvers and why each declined.
 *
 * Preconditions: built only through the named constructors.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     throw TenantResolutionException::notResolved('[header(X-Tenant-ID)] header absent');
 *
 * References: ADR-002; ADR-008; OWASP ASVS 5.0 V16.2.5.
 *
 * @api
 */
final class TenantResolutionException extends ProtocolException implements TenancyException
{
    public static function invalidTenantId(): self
    {
        return new self(TenancyCode::InvalidTenantId, 'The tenant identifier is not a canonical UUID (8-4-4-4-12 hexadecimal digits).');
    }

    public static function notResolved(string $trace): self
    {
        return new self(TenancyCode::TenantNotResolved, 'No resolver identified a tenant: ' . $trace);
    }
}
