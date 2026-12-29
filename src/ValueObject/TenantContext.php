<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\ValueObject;

use KaririCode\Tenancy\Enum\TenantStatus;
use KaririCode\Tenancy\Exception\InvalidTenantContextException;
use Stringable;

// ── ValueObject: TenantContext ───────────────────────────────────────
// What the application knows about the tenant a request serves.
// ─────────────────────────────────────────────────────────────────────

/**
 * Describes one tenant for the lifetime of a request: its id, name and
 * status, the PostgreSQL schema that holds its tables, the prefix of its
 * cache keys, and whatever plan or feature data the application attaches
 * as metadata. The loader builds it from the tenant store; the scopes and
 * bridges read it from the registry.
 *
 * The isolation data is checked here, before anything is bound: the
 * schema name is not empty, has no NUL byte, fits PostgreSQL's 63-byte
 * identifier limit (the server would cut a longer name, and two tenants
 * whose names share 63 bytes would share a schema) and is not `$user`,
 * which a search_path reads as the schema named after the account; the
 * cache prefix is one or more of A-Z, a-z, 0-9, `_`, `.` and `-`. Whether
 * two prefixes overlap is not checked: with the separator `.`, `acme` and
 * `acme.eu` share keys.
 *
 * Preconditions: the constructor throws InvalidTenantContextException
 * (9222, 9223) for isolation data that cannot isolate; metadata keys are
 * strings.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Tenancy\ValueObject\TenantContext;
 * use KaririCode\Tenancy\ValueObject\TenantId;
 *
 * $id = TenantId::fromString('0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e');
 *
 * $context = TenantContext::forTenant($id, 'Acme Corp')->withMetadata(['plan' => 'enterprise']);
 *
 * assert($context->isActive() && $context->cachePrefix === 't_0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e');
 * assert($context->metaValue('plan') === 'enterprise');
 * ```
 *
 * References: ADR-003; ADR-015; SPEC-001 §7; PostgreSQL 16, §4.1.1
 * (identifiers) and §20.11.1 (search_path).
 *
 * @see https://www.postgresql.org/docs/16/sql-syntax-lexical.html#SQL-SYNTAX-IDENTIFIERS
 *
 * @api
 */
final readonly class TenantContext implements Stringable
{
    /** PostgreSQL keeps NAMEDATALEN - 1 bytes of an identifier and cuts the rest. */
    public const int MAX_SCHEMA_NAME_BYTES = 63;

    /** In a search_path PostgreSQL reads this name, quoted too, as the schema named after the account. */
    private const string SCHEMA_OF_THE_ACCOUNT = '$user';

    private const string CACHE_PREFIX = '/\A[A-Za-z0-9_.-]+\z/';

    /**
     * @param array<string, mixed> $metadata plan, features, limits: the application's own data
     *
     * @throws InvalidTenantContextException 9222 for the schema name, 9223 for the cache prefix
     */
    public function __construct(
        public TenantId $id,
        public string $name,
        public TenantStatus $status,
        public string $schemaName,
        public string $cachePrefix,
        public array $metadata = [],
    ) {
        if ($schemaName === '') {
            throw InvalidTenantContextException::schemaNameEmpty($id);
        }

        if (str_contains($schemaName, "\0")) {
            throw InvalidTenantContextException::schemaNameWithNulByte($id);
        }

        if (strlen($schemaName) > self::MAX_SCHEMA_NAME_BYTES) {
            throw InvalidTenantContextException::schemaNameTooLong($id);
        }

        if ($schemaName === self::SCHEMA_OF_THE_ACCOUNT) {
            throw InvalidTenantContextException::schemaNameOfTheAccount($id);
        }

        if (preg_match(self::CACHE_PREFIX, $cachePrefix) !== 1) {
            throw InvalidTenantContextException::invalidCachePrefix($id);
        }
    }

    /**
     * A context whose schema defaults to the tenant id and whose cache
     * prefix is `t_{id}`. Attach metadata with withMetadata(); use the
     * constructor for another cache prefix.
     */
    public static function forTenant(
        TenantId $id,
        string $name,
        TenantStatus $status = TenantStatus::Active,
        ?string $schemaName = null,
    ): self {
        return new self(
            id: $id,
            name: $name,
            status: $status,
            schemaName: $schemaName ?? $id->value,
            cachePrefix: 't_' . $id->value,
        );
    }

    /** @param array<string, mixed> $metadata */
    public function withMetadata(array $metadata): self
    {
        return new self(
            id: $this->id,
            name: $this->name,
            status: $this->status,
            schemaName: $this->schemaName,
            cachePrefix: $this->cachePrefix,
            metadata: $metadata,
        );
    }

    public function isActive(): bool
    {
        return $this->status->allowsRequests();
    }

    /** The stored value, a stored null included, or $default when the key is absent. */
    public function metaValue(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->metadata) ? $this->metadata[$key] : $default;
    }

    #[\Override]
    public function __toString(): string
    {
        return sprintf('TenantContext(%s, %s, %s)', $this->id->value, $this->name, $this->status->value);
    }
}
