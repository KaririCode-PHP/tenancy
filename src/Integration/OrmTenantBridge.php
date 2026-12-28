<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Integration;

use KaririCode\Tenancy\Core\Registry\TenantRegistry;
use KaririCode\Tenancy\Core\Scope\DatabaseIsolationStrategy;
use KaririCode\Tenancy\Core\Scope\DatabaseScope;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

// ── Bridge: OrmTenantBridge ──────────────────────────────────────────
// What a query layer needs to keep each query inside the tenant.
// ─────────────────────────────────────────────────────────────────────

/**
 * Gives a query layer (kariricode/orm or any other) the two things it
 * needs per query, for the tenant bound in the registry, without naming a
 * type of that layer:
 *
 *   isolationStatement()  the statement to run first, inside each
 *                         transaction: a SET LOCAL for RlsParameter, which
 *                         ends with the transaction; a plain SET
 *                         search_path for SchemaSearchPath, which stays on
 *                         the session after it;
 *   tenantIdForQuery()    the value of the `tenant_id = ?` condition
 *                         (QueryCondition).
 *
 * Both are null when no tenant is bound and when the strategy does not use
 * them. Null does not undo an earlier SET search_path.
 *
 * Preconditions: with SchemaSearchPath, run RESET search_path before the
 * connection serves landlord queries or another request, or use
 * DatabaseConnectionHook, which does it on release; never use that strategy
 * behind a transaction-mode pooler.
 *
 * Thread-safety: immutable and shared; the tenant comes from the
 * registry's ContextStorage on every call.
 *
 * Side effects: isolationStatement() logs the statement at debug level.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Tenancy\Core\Registry\TenantRegistry;
 * use KaririCode\Tenancy\Core\Scope\DatabaseIsolationStrategy;
 * use KaririCode\Tenancy\Core\Scope\DatabaseScope;
 * use KaririCode\Tenancy\Integration\OrmTenantBridge;
 * use KaririCode\Tenancy\ValueObject\TenantContext;
 * use KaririCode\Tenancy\ValueObject\TenantId;
 *
 * $id = TenantId::fromString('0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e');
 * $acme = TenantContext::forTenant($id, 'Acme Corp', schemaName: 'tenant_acme');
 * $registry = new TenantRegistry();
 * $scope = new DatabaseScope(DatabaseIsolationStrategy::QueryCondition);
 * $bridge = new OrmTenantBridge($scope, $registry);
 *
 * assert($bridge->tenantIdForQuery() === null);
 * $registry->set($acme);
 * assert($bridge->tenantIdForQuery() === $id->value);   // for WHERE tenant_id = ?
 * ```
 *
 * References: ADR-003; ADR-010.
 *
 * @api
 */
final readonly class OrmTenantBridge
{
    public function __construct(
        private DatabaseScope $scope,
        private TenantRegistry $registry,
        private LoggerInterface $logger = new NullLogger(),
    ) {}

    public function isolationStatement(): ?string
    {
        $tenant = $this->registry->currentOrNull();
        $sql = $tenant === null ? null : $this->scope->isolationSql($tenant);

        if ($tenant !== null && $sql !== null) {
            $this->logger->debug('Tenant isolation statement', ['sql' => $sql, 'strategy' => $this->scope->strategy->value, 'tenant_id' => $tenant->id->value]);
        }

        return $sql;
    }

    public function tenantIdForQuery(): ?string
    {
        return $this->scope->strategy === DatabaseIsolationStrategy::QueryCondition
            ? $this->registry->currentOrNull()?->id->value
            : null;
    }
}
