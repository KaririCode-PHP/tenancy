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
 * ```php
 * use KaririCode\Http\Core\Factory\HttpFactory;
 * use KaririCode\Tenancy\Contract\TenantLoader;
 * use KaririCode\Tenancy\Core\Bootstrap\ResolveTenant;
 * use KaririCode\Tenancy\Core\Registry\TenantRegistry;
 * use KaririCode\Tenancy\Core\Resolver\HeaderTenantResolver;
 * use KaririCode\Tenancy\Exception\TenantNotFoundException;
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
 * $request = (new HttpFactory())->createServerRequest('GET', 'https://api.example.com/invoices')
 *     ->withHeader('X-Tenant-ID', '0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e');
 *
 * try {
 *     $resolveTenant->bootstrap($request);
 * } catch (TenantNotFoundException $refused) {
 *     assert($refused->tenantId?->value === '0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e');
 * }
 * assert(isset($refused));
 * ```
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
