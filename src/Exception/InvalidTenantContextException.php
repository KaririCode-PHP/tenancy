<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Exception;

use KaririCode\Exception\ValidationException;
use KaririCode\Tenancy\ValueObject\TenantId;

// ── Exception: InvalidTenantContextException ─────────────────────────
// A tenant context carries isolation data that cannot isolate (9222–9223).
// ─────────────────────────────────────────────────────────────────────

/**
 * Reports a tenant context built with a schema name or a cache prefix
 * that would not isolate the tenant: an empty schema name, one with a NUL
 * byte, or one longer than PostgreSQL's 63-byte identifier limit, which
 * the server cuts, so two tenants whose names share 63 bytes would share
 * a schema (9222); a cache prefix outside A-Z, a-z, 0-9, `_`, `.` and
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
 *     throw InvalidTenantContextException::invalidSchemaName($id, 'must not be empty');
 *
 * References: ADR-003; ADR-008; PostgreSQL 16, §4.1.1 (identifiers).
 *
 * @see https://www.postgresql.org/docs/16/sql-syntax-lexical.html#SQL-SYNTAX-IDENTIFIERS
 *
 * @api
 */
final class InvalidTenantContextException extends ValidationException implements TenancyException
{
    public static function invalidSchemaName(TenantId $id, string $constraint): self
    {
        return new self(TenancyCode::InvalidSchemaName, 'The schema name of tenant ' . self::quote($id->value) . " {$constraint}.");
    }

    public static function invalidCachePrefix(TenantId $id): self
    {
        return new self(TenancyCode::InvalidCachePrefix, 'The cache prefix of tenant ' . self::quote($id->value) . ' must be one or more of A-Z, a-z, 0-9, _, . and -.');
    }
}
