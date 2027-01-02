<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Integration;

use DateInterval;
use KaririCode\Tenancy\Exception\InvalidCacheKeyException;
use KaririCode\Tenancy\Core\Registry\TenantRegistry;
use KaririCode\Tenancy\Core\Scope\CacheScope;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Psr\SimpleCache\CacheInterface;

// ── Bridge: CacheTenantBridge ────────────────────────────────────────
// A PSR-16 cache that keeps each tenant in its own keyspace.
// ─────────────────────────────────────────────────────────────────────

/**
 * Decorates a PSR-16 cache so every key lands in the keyspace of the
 * tenant bound in the registry: get('user_42') reads `t_{id}.user_42`
 * from the inner cache. With no tenant bound (landlord code, a console
 * command) keys pass unchanged.
 *
 * It keeps no copy of the tenant and reads the registry on every call,
 * so releasing the tenant releases the cache too (ADR-003). getMultiple()
 * answers every requested key, under the caller's own key, never a
 * prefixed one. clear() fails closed: PSR-16 cannot flush one tenant, so
 * with a tenant bound it returns false and logs a warning instead of
 * evicting every tenant's entries; with none bound it flushes the store
 * (ADR-006).
 *
 * Preconditions: inject the bridge by its class; binding PSR-16's
 * CacheInterface to it would make the provider wrap it in itself.
 *
 * Thread-safety: immutable and shared; the tenant comes from the
 * registry's ContextStorage on every call.
 *
 * Side effects: those of the inner cache; a refused clear() logs a
 * warning.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Tenancy\Core\Registry\TenantRegistry;
 * use KaririCode\Tenancy\Core\Scope\CacheScope;
 * use KaririCode\Tenancy\Integration\CacheTenantBridge;
 * use KaririCode\Tenancy\ValueObject\TenantContext;
 * use KaririCode\Tenancy\ValueObject\TenantId;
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
 * $id = TenantId::fromString('0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e');
 * $acme = TenantContext::forTenant($id, 'Acme Corp', schemaName: 'tenant_acme');
 * $registry = new TenantRegistry();
 * $cache = new CacheTenantBridge($store, new CacheScope(), $registry);
 *
 * $registry->run($acme, static fn (): bool => $cache->set('plan', 'enterprise'));
 *
 * assert(array_keys($store->items) === ['t_0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e.plan']);
 * ```
 *
 * References: ADR-003; ADR-006; PSR-16.
 *
 * @see https://www.php-fig.org/psr/psr-16/
 *
 * @api
 */
final readonly class CacheTenantBridge implements CacheInterface
{
    public function __construct(
        private CacheInterface $inner,
        private CacheScope $scope,
        private TenantRegistry $registry,
        private LoggerInterface $logger = new NullLogger(),
    ) {}

    #[\Override]
    public function get(string $key, mixed $default = null): mixed
    {
        return $this->inner->get($this->key($key), $default);
    }

    #[\Override]
    public function set(string $key, mixed $value, DateInterval|int|null $ttl = null): bool
    {
        // By position: PSR-16 fixes the order of the parameters, and a cache may name them in its own way
        return $this->inner->set(...[$this->key($key), $value, $ttl]);
    }

    #[\Override]
    public function delete(string $key): bool
    {
        return $this->inner->delete($this->key($key));
    }

    /**
     * Flushes the store only when no tenant is bound; with a tenant bound
     * it returns false (PSR-16 failure) and leaves every entry in place.
     */
    #[\Override]
    public function clear(): bool
    {
        $tenant = $this->registry->currentOrNull();

        if ($tenant === null) {
            return $this->inner->clear();
        }

        $this->logger->warning('Cache clear() refused in tenant scope: it would evict every tenant', ['tenant_id' => $tenant->id->value]);

        return false;
    }

    /**
     * @param iterable<string> $keys
     *
     * @return array<string, mixed>
     */
    #[\Override]
    public function getMultiple(iterable $keys, mixed $default = null): array
    {
        $requested = [];

        foreach ($keys as $key) {
            $requested[$key] = $this->key($key);
        }

        $found = $this->inner->getMultiple(array_values($requested), $default);
        $found = is_array($found) ? $found : iterator_to_array($found);

        return array_map(static fn(string $inner): mixed => array_key_exists($inner, $found) ? $found[$inner] : $default, $requested);
    }

    /**
     * Every key is checked before anything is written: an illegal one
     * throws the PSR-16 InvalidArgumentException and nothing is sent.
     *
     * @param iterable<mixed, mixed> $values
     *
     * @throws InvalidCacheKeyException 9221 for a key that is neither a string nor an integer
     *
     * @psalm-suppress MixedAssignment PSR-16 values are opaque and pass through untouched, and Psalm reports any mixed assignment (E-077)
     */
    #[\Override]
    public function setMultiple(iterable $values, DateInterval|int|null $ttl = null): bool
    {
        $prefixed = [];

        foreach ($values as $key => $value) {
            $prefixed[$this->legalKey($key)] = $value;
        }

        return $this->inner->setMultiple($prefixed, $ttl);
    }

    /** @param iterable<string> $keys */
    #[\Override]
    public function deleteMultiple(iterable $keys): bool
    {
        $prefixed = [];

        foreach ($keys as $key) {
            $prefixed[] = $this->key($key);
        }

        return $this->inner->deleteMultiple($prefixed);
    }

    #[\Override]
    public function has(string $key): bool
    {
        return $this->inner->has($this->key($key));
    }

    private function legalKey(mixed $key): string
    {
        return is_string($key) || is_int($key)
            ? $this->key((string) $key)
            : throw InvalidCacheKeyException::illegalKey(get_debug_type($key));
    }

    private function key(string $key): string
    {
        $tenant = $this->registry->currentOrNull();

        return $tenant === null ? $key : $this->scope->prefix($key, $tenant);
    }
}
