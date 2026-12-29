<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Exception;

use KaririCode\Exception\ProtocolException;
use KaririCode\Exception\ErrorCode;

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
 * logs. The resolution trace, in $trace, names the resolvers and why each
 * declined.
 *
 * Preconditions: built only through the named constructors.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Factory\HttpFactory;
 * use KaririCode\Tenancy\Contract\TenantLoader;
 * use KaririCode\Tenancy\Core\Bootstrap\ResolveTenant;
 * use KaririCode\Tenancy\Core\Registry\TenantRegistry;
 * use KaririCode\Tenancy\Core\Resolver\HeaderTenantResolver;
 * use KaririCode\Tenancy\Exception\TenancyCode;
 * use KaririCode\Tenancy\Exception\TenantResolutionException;
 * use KaririCode\Tenancy\ValueObject\TenantContext;
 * use KaririCode\Tenancy\ValueObject\TenantId;
 *
 * $loader = new class implements TenantLoader {
 *     public function find(TenantId $id): ?TenantContext
 *     {
 *         return null;
 *     }
 * };
 * $resolveTenant = new ResolveTenant(new HeaderTenantResolver(), new TenantRegistry(), $loader);
 * $request = (new HttpFactory())->createServerRequest('GET', 'https://api.example.com/invoices');
 *
 * try {
 *     $resolveTenant->bootstrap($request);
 * } catch (TenantResolutionException $refused) {
 *     assert($refused->errorCode === TenancyCode::TenantNotResolved);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-002; ADR-008; OWASP ASVS 5.0 V16.2.5.
 *
 * @api
 */
final class TenantResolutionException extends ProtocolException implements TenancyException
{
    /** Why each resolver of the chain declined, as the resolvers reported it: names of the configuration, never what the request carried. */
    public private(set) ?string $trace = null;

    /**
     * @deprecated 5.1.0 Private in 6.0.0: build it through its named constructors (Specification 4.8.1 §8.4; ADR-013).
     */
    public function __construct(ErrorCode $errorCode, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $errorCode, message: $message, previous: $previous);
    }

    public static function invalidTenantId(): self
    {
        return new self(TenancyCode::InvalidTenantId, 'The tenant identifier is not a canonical UUID (8-4-4-4-12 hexadecimal digits).');
    }

    /** @param string $trace what each resolver of the chain reported, kept in $trace and out of the message */
    public static function notResolved(string $trace): self
    {
        $unresolved = new self(TenancyCode::TenantNotResolved, 'No resolver identified a tenant.');
        $unresolved->trace = $trace;

        return $unresolved;
    }
}
