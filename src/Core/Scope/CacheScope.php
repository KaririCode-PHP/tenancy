<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Core\Scope;

use KaririCode\Tenancy\Contract\TenantScope;
use KaririCode\Tenancy\Exception\ConfigurationException;
use KaririCode\Tenancy\Exception\UnsupportedSubjectException;
use KaririCode\Tenancy\ValueObject\TenantContext;

// ── Scope: CacheScope ────────────────────────────────────────────────
// Puts a cache key in the tenant's keyspace.
// ─────────────────────────────────────────────────────────────────────

/**
 * Prefixes a cache key with the tenant's cache prefix and a separator,
 * `.` by default: `user_42` becomes `t_{id}.user_42`. PSR-16 reserves
 * `{}()/\@:`, so `:` can never be the separator; the default prefix
 * holds the tenant id with its hyphens, which PSR-16 implementations may
 * accept beyond the guaranteed A-Z, a-z, 0-9, `_` and `.` (kariricode/
 * cache does), and takes 39 of the 64 characters PSR-16 guarantees for a
 * whole key (SPEC-001 §11, L-2).
 *
 * Preconditions: the separator is one or more of A-Z, a-z, 0-9, `_`, `.`
 * and `-`, or the constructor throws ConfigurationException (9240);
 * apply() takes a string key, or throws UnsupportedSubjectException
 * (9220).
 *
 * Thread-safety: immutable and shared.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Tenancy\Core\Scope\CacheScope;
 * use KaririCode\Tenancy\ValueObject\TenantContext;
 * use KaririCode\Tenancy\ValueObject\TenantId;
 *
 * $id = TenantId::fromString('0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e');
 * $acme = TenantContext::forTenant($id, 'Acme Corp', schemaName: 'tenant_acme');
 * $scope = new CacheScope();
 *
 * $key = $scope->prefix('user_42', $acme);
 *
 * assert($key === 't_0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e.user_42');
 * assert($scope->strip($key, $acme) === 'user_42');
 * ```
 *
 * References: ADR-003; ADR-006; PSR-16 §1.4 (keys).
 *
 * @see https://www.php-fig.org/psr/psr-16/
 *
 * @api
 */
final readonly class CacheScope implements TenantScope
{
    private const string SEPARATOR = '/\A[A-Za-z0-9_.-]+\z/';

    /** @throws ConfigurationException 9240 for a separator outside A-Z, a-z, 0-9, _, . and - */
    public function __construct(private string $separator = '.')
    {
        if (preg_match(self::SEPARATOR, $separator) !== 1) {
            throw ConfigurationException::cacheSeparatorInvalid();
        }
    }

    #[\Override]
    public function apply(mixed $subject, TenantContext $context): mixed
    {
        return is_string($subject)
            ? $this->prefix($subject, $context)
            : throw UnsupportedSubjectException::forScope(self::class, get_debug_type($subject));
    }

    public function prefix(string $key, TenantContext $context): string
    {
        return $context->cachePrefix . $this->separator . $key;
    }

    /** The key without the tenant's prefix, or null when the key is not in the tenant's keyspace. */
    public function strip(string $prefixedKey, TenantContext $context): ?string
    {
        $prefix = $context->cachePrefix . $this->separator;

        return str_starts_with($prefixedKey, $prefix) ? substr($prefixedKey, strlen($prefix)) : null;
    }
}
