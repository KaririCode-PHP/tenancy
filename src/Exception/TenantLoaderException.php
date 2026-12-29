<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Exception;

use KaririCode\Exception\RuntimeException;
use KaririCode\Exception\ErrorCode;
use KaririCode\Tenancy\ValueObject\TenantId;

// ── Exception: TenantLoaderException ─────────────────────────────────
// The loader broke its contract (9231).
// ─────────────────────────────────────────────────────────────────────

/**
 * Reports a TenantLoader that returned the context of another tenant than
 * the one it was asked for. ResolveTenant refuses to bind it: a loader bug
 * must never put a request in the wrong tenant.
 *
 * Preconditions: built only through the named constructor.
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
 * use KaririCode\Tenancy\Exception\TenantLoaderException;
 * use KaririCode\Tenancy\ValueObject\TenantContext;
 * use KaririCode\Tenancy\ValueObject\TenantId;
 *
 * $loader = new class implements TenantLoader {
 *     public function find(TenantId $id): ?TenantContext
 *     {
 *         $other = TenantId::fromString('0190a5c1-0000-7000-8000-000000000001');
 *         return TenantContext::forTenant($other, 'Globex');
 *     }
 * };
 * $resolveTenant = new ResolveTenant(new HeaderTenantResolver(), new TenantRegistry(), $loader);
 * $request = (new HttpFactory())->createServerRequest('GET', 'https://api.example.com/invoices')
 *     ->withHeader('X-Tenant-ID', '0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e');
 *
 * try {
 *     $resolveTenant->bootstrap($request);
 * } catch (TenantLoaderException $refused) {
 *     assert($refused->resolvedId?->value === '0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e');
 *     assert($refused->loadedId?->value !== '0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-008; SPEC-001 §5.
 *
 * @api
 */
final class TenantLoaderException extends RuntimeException implements TenancyException
{
    /** The tenant the request resolved to. */
    public private(set) ?TenantId $resolvedId = null;

    /** The tenant whose context the loader returned. */
    public private(set) ?TenantId $loadedId = null;

    /**
     * @deprecated 5.1.0 Private in 6.0.0: build it through its named constructors (Specification 4.8.1 §8.4; ADR-013).
     */
    public function __construct(ErrorCode $errorCode, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $errorCode, message: $message, previous: $previous);
    }

    public static function contextMismatch(TenantId $resolved, TenantId $loaded): self
    {
        $mismatch = new self(TenancyCode::LoaderContextMismatch, 'The tenant loader returned the context of ' . self::quote($loaded->value) . ' for tenant ' . self::quote($resolved->value) . '; nothing was bound.');
        $mismatch->resolvedId = $resolved;
        $mismatch->loadedId = $loaded;

        return $mismatch;
    }
}
