<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Exception;

use KaririCode\Exception\ValidationException;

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
 *     throw UnsupportedSubjectException::forScope(CacheScope::class, 'int');
 *
 * References: ADR-003; ADR-008.
 *
 * @api
 */
final class UnsupportedSubjectException extends ValidationException implements TenancyException
{
    public static function forScope(string $scope, string $type): self
    {
        return new self(TenancyCode::UnsupportedSubject, "{$scope} cannot apply to a subject of type {$type}.");
    }
}
