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
 * ```php
 * use KaririCode\Tenancy\Core\Registry\TenantRegistry;
 * use KaririCode\Tenancy\Core\Scope\CacheScope;
 * use KaririCode\Tenancy\Exception\InvalidCacheKeyException;
 * use KaririCode\Tenancy\Integration\CacheTenantBridge;
 * use Psr\SimpleCache\CacheInterface;
 *
 * $store = new class implements CacheInterface {
 *     public array $items = [];
 *     public function get(string $key, mixed $default = null): mixed
 *     {
 *         return $this->items[$key] ?? $default;
 *     }
 *     public function set(string $key, mixed $value, $ttl = null): bool
 *     {
 *         $this->items[$key] = $value;
 *         return true;
 *     }
 *     public function delete(string $key): bool { unset($this->items[$key]); return true; }
 *     public function clear(): bool { $this->items = []; return true; }
 *     public function getMultiple(iterable $keys, mixed $default = null): iterable { return []; }
 *     public function setMultiple(iterable $values, $ttl = null): bool { return true; }
 *     public function deleteMultiple(iterable $keys): bool { return true; }
 *     public function has(string $key): bool { return isset($this->items[$key]); }
 * };
 * $cache = new CacheTenantBridge($store, new CacheScope(), new TenantRegistry());
 * $values = (static fn () => yield 1.5 => 'pro')();
 *
 * try {
 *     $cache->setMultiple($values);
 * } catch (InvalidCacheKeyException $refused) {
 *     assert($refused->givenType === 'float');
 * }
 * assert(isset($refused) && $store->items === []);
 * ```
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
