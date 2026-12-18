<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Exception;

use KaririCode\Exception\ValidationException;
use KaririCode\Exception\ErrorCode;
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
    /** The debug type of the key given. */
    public private(set) ?string $givenType = null;

    /**
     * @deprecated 5.1.0 Private in 6.0.0: build it through its named constructors (Specification 4.8.1 §8.4; ADR-013).
     */
    public function __construct(ErrorCode $errorCode, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $errorCode, message: $message, previous: $previous);
    }

    public static function illegalKey(string $type): self
    {
        $illegal = new self(TenancyCode::IllegalCacheKey, "A PSR-16 key is a string or an integer; {$type} given.");
        $illegal->givenType = $type;

        return $illegal;
    }
}
