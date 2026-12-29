<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Exception;

use KaririCode\Exception\ValidationException;
use KaririCode\Exception\ErrorCode;
use KaririCode\Tenancy\ValueObject\TenantId;

// ── Exception: InvalidTenantContextException ─────────────────────────
// A tenant context carries isolation data that cannot isolate (9222–9223).
// ─────────────────────────────────────────────────────────────────────

/**
 * Reports a tenant context built with a schema name or a cache prefix
 * that would not isolate the tenant: an empty schema name, one with a NUL
 * byte, one longer than PostgreSQL's 63-byte identifier limit, which the
 * server cuts, so two tenants whose names share 63 bytes would share a
 * schema, or `$user`, which a search_path reads as the schema named after
 * the account (9222); a cache prefix outside A-Z, a-z, 0-9, `_`, `.` and
 * `-` (9223). The loader builds contexts from the tenant store, so the
 * failure surfaces there, before anything is bound.
 *
 * Preconditions: built only through the named constructors.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Tenancy\Exception\InvalidTenantContextException;
 * use KaririCode\Tenancy\Exception\TenancyCode;
 * use KaririCode\Tenancy\ValueObject\TenantContext;
 * use KaririCode\Tenancy\ValueObject\TenantId;
 *
 * $id = TenantId::fromString('0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e');
 *
 * try {
 *     TenantContext::forTenant($id, 'Acme Corp', schemaName: str_repeat('a', 64));
 * } catch (InvalidTenantContextException $refused) {
 *     assert($refused->errorCode === TenancyCode::InvalidSchemaName);
 *     assert($refused->tenantId === $id);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-003; ADR-008; ADR-015; PostgreSQL 16, §4.1.1
 * (identifiers).
 *
 * @see https://www.postgresql.org/docs/16/sql-syntax-lexical.html#SQL-SYNTAX-IDENTIFIERS
 *
 * @api
 */
final class InvalidTenantContextException extends ValidationException implements TenancyException
{
    /** The tenant whose context carries the data. */
    public private(set) ?TenantId $tenantId = null;

    /**
     * @deprecated 5.1.0 Private in 6.0.0: build it through its named constructors (Specification 4.8.1 §8.4; ADR-013).
     */
    public function __construct(ErrorCode $errorCode, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $errorCode, message: $message, previous: $previous);
    }

    public static function schemaNameEmpty(TenantId $id): self
    {
        $invalid = new self(TenancyCode::InvalidSchemaName, 'The schema name of tenant ' . self::quote($id->value) . ' must not be empty.');
        $invalid->tenantId = $id;

        return $invalid;
    }

    public static function schemaNameWithNulByte(TenantId $id): self
    {
        $invalid = new self(TenancyCode::InvalidSchemaName, 'The schema name of tenant ' . self::quote($id->value) . ' must not contain a NUL byte.');
        $invalid->tenantId = $id;

        return $invalid;
    }

    public static function schemaNameTooLong(TenantId $id): self
    {
        $invalid = new self(TenancyCode::InvalidSchemaName, 'The schema name of tenant ' . self::quote($id->value) . ' is longer than the 63 bytes PostgreSQL keeps of an identifier.');
        $invalid->tenantId = $id;

        return $invalid;
    }

    public static function schemaNameOfTheAccount(TenantId $id): self
    {
        $invalid = new self(TenancyCode::InvalidSchemaName, 'The schema name of tenant ' . self::quote($id->value) . ' must not be "$user", which PostgreSQL reads as the schema named after the account.');
        $invalid->tenantId = $id;

        return $invalid;
    }

    public static function invalidCachePrefix(TenantId $id): self
    {
        $invalid = new self(TenancyCode::InvalidCachePrefix, 'The cache prefix of tenant ' . self::quote($id->value) . ' must be one or more of A-Z, a-z, 0-9, _, . and -.');
        $invalid->tenantId = $id;

        return $invalid;
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use schemaNameEmpty(), schemaNameWithNulByte() or schemaNameTooLong(), which do not take a text (Specification 4.8.1 §8.4; ADR-013).
     */
    public static function invalidSchemaName(TenantId $id, string $constraint): self
    {
        return new self(TenancyCode::InvalidSchemaName, 'The schema name of tenant ' . self::quote($id->value) . " {$constraint}.");
    }
}
