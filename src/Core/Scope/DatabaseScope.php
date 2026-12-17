<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Core\Scope;

use KaririCode\Tenancy\Contract\TenantScope;
use KaririCode\Tenancy\Exception\ConfigurationException;
use KaririCode\Tenancy\ValueObject\TenantContext;

// ── Scope: DatabaseScope ─────────────────────────────────────────────
// The statement that confines a database connection to a tenant.
// ─────────────────────────────────────────────────────────────────────

/**
 * Gives the SQL that confines a PostgreSQL connection to the tenant, for
 * the strategy chosen:
 *
 *   SchemaSearchPath  SET search_path TO "{schema}" — the schema name is
 *                     quoted as an identifier, embedded quotes doubled,
 *                     so a malformed name in the tenant store cannot
 *                     break out of it (TenantContext has already refused
 *                     NUL bytes and names PostgreSQL would cut).
 *   RlsParameter      SET LOCAL {parameter} = '{tenant id}' — the id is a
 *                     validated UUID; the parameter name is configuration,
 *                     checked here as a custom PostgreSQL parameter (two
 *                     identifiers joined by a dot), since a one-part name
 *                     is either unknown to the server or a built-in one.
 *   QueryCondition    none — the query layer adds `tenant_id = ?` with
 *                     OrmTenantBridge::tenantIdForQuery().
 *
 * SET LOCAL lasts until the end of the transaction, so the ORM runs it
 * inside each transaction; DatabaseConnectionHook sets the same parameter
 * for the whole session instead (ADR-010).
 *
 * Preconditions: the parameter name is a custom PostgreSQL parameter, or
 * the constructor throws ConfigurationException (9240).
 *
 * Thread-safety: immutable and shared.
 *
 * Side effects: none; the caller runs the statement.
 *
 * Example:
 *
 *     (new DatabaseScope(DatabaseIsolationStrategy::RlsParameter))->isolationSql($context);
 *     // SET LOCAL app.tenant_id = '0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e'
 *
 * References: ADR-003; ADR-010; PostgreSQL 16, SET, §4.1.1 and §20.16
 * (customized options).
 *
 * @see https://www.postgresql.org/docs/16/runtime-config-custom.html
 *
 * @api
 */
final readonly class DatabaseScope implements TenantScope
{
    private const string CUSTOM_PARAMETER = '/\A[A-Za-z_][A-Za-z0-9_]*\.[A-Za-z_][A-Za-z0-9_]*\z/';

    /** @throws ConfigurationException 9240 when the parameter name is not a custom PostgreSQL parameter */
    public function __construct(
        public DatabaseIsolationStrategy $strategy = DatabaseIsolationStrategy::SchemaSearchPath,
        public string $rlsParameter = 'app.tenant_id',
    ) {
        if (preg_match(self::CUSTOM_PARAMETER, $rlsParameter) !== 1) {
            throw ConfigurationException::invalidOption('rls_parameter', 'must be two SQL identifiers joined by a dot, such as app.tenant_id');
        }
    }

    /** The isolation statement; the subject unchanged for QueryCondition. */
    #[\Override]
    public function apply(mixed $subject, TenantContext $context): mixed
    {
        return $this->isolationSql($context) ?? $subject;
    }

    /** The statement that confines a connection to the tenant, or null for QueryCondition. */
    public function isolationSql(TenantContext $context): ?string
    {
        return match ($this->strategy) {
            DatabaseIsolationStrategy::SchemaSearchPath => $this->searchPathSql($context),
            DatabaseIsolationStrategy::RlsParameter => "SET LOCAL {$this->rlsParameter} = '{$context->id->value}'",
            DatabaseIsolationStrategy::QueryCondition => null,
        };
    }

    /** The statement that points search_path at the tenant's schema, whatever the strategy. */
    public function searchPathSql(TenantContext $context): string
    {
        return 'SET search_path TO "' . str_replace(search: '"', replace: '""', subject: $context->schemaName) . '"';
    }
}
