<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Support;

use DateInterval;
use Psr\SimpleCache\CacheInterface;

// ── Support: MemoryCache ─────────────────────────────────────────────
// A PSR-16 cache in an array, so the suites can read the inner keys.
// ─────────────────────────────────────────────────────────────────────

/**
 * Keeps entries in $entries, keyed as the bridge sent them; TTLs are
 * ignored. getMultiple() answers only the keys it has, as a cache may, and
 * set() has parameter names of its own, as PHP allows.
 */
final class MemoryCache implements CacheInterface
{
    /** @var array<string, mixed> */
    public array $entries = [];

    public bool $cleared = false;

    public function get(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->entries) ? $this->entries[$key] : $default;
    }

    public function set(string $id, mixed $data, DateInterval|int|null $lifetime = null): bool
    {
        $this->entries[$id] = $data;

        return true;
    }

    public function delete(string $key): bool
    {
        unset($this->entries[$key]);

        return true;
    }

    public function clear(): bool
    {
        $this->entries = [];
        $this->cleared = true;

        return true;
    }

    /**
     * @param iterable<string> $keys
     *
     * @return \Generator<string, mixed>
     */
    public function getMultiple(iterable $keys, mixed $default = null): \Generator
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $this->entries)) {
                yield $key => $this->entries[$key];
            }
        }
    }

    /** @param iterable<mixed, mixed> $values */
    public function setMultiple(iterable $values, DateInterval|int|null $ttl = null): bool
    {
        foreach ($values as $key => $value) {
            if (is_string($key) || is_int($key)) {
                $this->entries[(string) $key] = $value;
            }
        }

        return true;
    }

    /** @param iterable<string> $keys */
    public function deleteMultiple(iterable $keys): bool
    {
        foreach ($keys as $key) {
            unset($this->entries[$key]);
        }

        return true;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->entries);
    }
}
