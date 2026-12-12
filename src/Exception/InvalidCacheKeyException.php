<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Exception;

use KaririCode\Exception\ValidationException;
use Psr\SimpleCache\InvalidArgumentException;

// ── Exception: InvalidCacheKeyException ──────────────────────────────
// A setMultiple() key is neither a string nor an integer (9221).
// ─────────────────────────────────────────────────────────────────────

/**
 * Reports an illegal key given to CacheTenantBridge::setMultiple(), as
 * PSR-16 requires: the bridge throws the PSR-16 InvalidArgumentException
 * instead of casting the key, and writes nothing of the batch.
 *
 * Preconditions: built only through the named constructor.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     throw InvalidCacheKeyException::illegalKey('float');
 *
 * References: ADR-006; ADR-008; PSR-16 §1.4 (keys) and §2 (exceptions).
 *
 * @see https://www.php-fig.org/psr/psr-16/
 *
 * @api
 */
final class InvalidCacheKeyException extends ValidationException implements TenancyException, InvalidArgumentException
{
    public static function illegalKey(string $type): self
    {
        return new self(TenancyCode::IllegalCacheKey, "A PSR-16 key is a string or an integer; {$type} given.");
    }
}
