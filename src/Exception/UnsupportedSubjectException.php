<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Exception;

use KaririCode\Exception\ValidationException;
use KaririCode\Exception\ErrorCode;

// ── Exception: UnsupportedSubjectException ───────────────────────────
// A scope was asked to apply to a subject it cannot transform (9220).
// ─────────────────────────────────────────────────────────────────────

/**
 * Reports a subject of the wrong type given to TenantScope::apply(): a
 * cache key that is not a string, a log context that is not an array.
 * The typed methods (CacheScope::prefix(), LogScope::enrich()) cannot
 * receive one.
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
 * use KaririCode\Tenancy\Core\Scope\CacheScope;
 * use KaririCode\Tenancy\Exception\UnsupportedSubjectException;
 * use KaririCode\Tenancy\ValueObject\TenantContext;
 * use KaririCode\Tenancy\ValueObject\TenantId;
 *
 * $id = TenantId::fromString('0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e');
 * $acme = TenantContext::forTenant($id, 'Acme Corp', schemaName: 'tenant_acme');
 *
 * try {
 *     (new CacheScope())->apply(42, $acme);
 * } catch (UnsupportedSubjectException $refused) {
 *     assert($refused->givenType === 'int');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-003; ADR-008.
 *
 * @api
 */
final class UnsupportedSubjectException extends ValidationException implements TenancyException
{
    /** The scope that refused the subject. */
    public private(set) ?string $scope = null;

    /** The debug type of the subject. */
    public private(set) ?string $givenType = null;

    /**
     * @deprecated 5.1.0 Private in 6.0.0: build it through its named constructors (Specification 4.8.1 §8.4; ADR-013).
     */
    public function __construct(ErrorCode $errorCode, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $errorCode, message: $message, previous: $previous);
    }

    public static function forScope(string $scope, string $type): self
    {
        $unsupported = new self(TenancyCode::UnsupportedSubject, "{$scope} cannot apply to a subject of type {$type}.");
        $unsupported->scope = $scope;
        $unsupported->givenType = $type;

        return $unsupported;
    }
}
