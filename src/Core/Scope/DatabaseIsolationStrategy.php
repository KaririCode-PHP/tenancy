<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Core\Scope;

// ── Scope: DatabaseIsolationStrategy ─────────────────────────────────
// How the database keeps one tenant's rows away from another's.
// ─────────────────────────────────────────────────────────────────────

/**
 * Chooses the isolation DatabaseScope expresses: a PostgreSQL schema per
 * tenant reached through search_path, shared tables guarded by PostgreSQL
 * row-level security policies that read a session parameter, or a
 * `tenant_id = ?` condition the query layer adds to every statement,
 * which works on any database.
 *
 * ARFA 1.3 E-003: backed because the values are those of the `strategy`
 * option.
 *
 * Preconditions: none; the cases are constants.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Tenancy\Core\Scope\DatabaseIsolationStrategy;
 * use KaririCode\Tenancy\Core\Scope\DatabaseScope;
 * use KaririCode\Tenancy\ValueObject\TenantContext;
 * use KaririCode\Tenancy\ValueObject\TenantId;
 *
 * $id = TenantId::fromString('0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e');
 * $acme = TenantContext::forTenant($id, 'Acme Corp', schemaName: 'tenant_acme');
 * $strategy = DatabaseIsolationStrategy::from('query_condition');
 *
 * assert((new DatabaseScope($strategy))->isolationSql($acme) === null);
 * ```
 *
 * References: ADR-003; ADR-010; PostgreSQL 16, §5.9 (schemas) and §5.8
 * (row security policies).
 *
 * @see https://www.postgresql.org/docs/16/ddl-rowsecurity.html
 *
 * @api
 */
enum DatabaseIsolationStrategy: string
{
    /** One schema per tenant, provisioned at onboarding; PostgreSQL. */
    case SchemaSearchPath = 'schema_search_path';

    /** Shared tables with row-level security policies on every tenant table; PostgreSQL. */
    case RlsParameter = 'rls_parameter';

    /** A tenant_id column on every table and a WHERE condition on every query; any database. */
    case QueryCondition = 'query_condition';
}
