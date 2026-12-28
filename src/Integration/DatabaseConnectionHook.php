<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Integration;

use KaririCode\Database\Contract\Connection;
use KaririCode\Tenancy\Contract\TenantLifecycleHook;
use KaririCode\Tenancy\Core\Scope\DatabaseIsolationStrategy;
use KaririCode\Tenancy\Core\Scope\DatabaseScope;
use KaririCode\Tenancy\ValueObject\TenantContext;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

// ── Bridge: DatabaseConnectionHook ───────────────────────────────────
// Confines a kariricode/database connection's session to the tenant.
// ─────────────────────────────────────────────────────────────────────

/**
 * Sets the session of a PostgreSQL connection for the tenant when the
 * registry activates it, and resets it when the tenant is released, so
 * the next request does not find the tenant on a pooled connection:
 *
 *   SchemaSearchPath  activate: SET search_path TO "{schema}"
 *                     release:  RESET search_path
 *   RlsParameter      activate: SELECT set_config($1, $2, false)
 *                     release:  SELECT set_config($1, '', false)
 *   QueryCondition    nothing: the query layer adds the condition.
 *
 * The row-level security parameter is set for the session (the third
 * argument false) and bound as parameters, not interpolated: a
 * transaction-local value (true, or SET LOCAL) outside a transaction is
 * gone before the next statement, which is how the 4.1.0 draft's
 * DatabaseConnectionBridge lost it. After the release the parameter is
 * empty, so policies that read it match no tenant (ADR-010).
 *
 * The hook keeps no tenant: the registry hands it the context on both
 * transitions. After a reconnect, activate again with the current
 * tenant: `$hook->onTenantActivated($registry->current())`.
 *
 * Preconditions: kariricode/database ^5.0 is installed and the connection
 * is PostgreSQL and one session, not one that splits reads and writes; no
 * transaction is open when a tenant is bound or released, because
 * PostgreSQL undoes the statement if that transaction is rolled back later,
 * and the session has the previous tenant again. With a
 * transaction-mode pooler between the application and the server, sessions
 * are shared, so do not use this hook: run
 * OrmTenantBridge::isolationStatement(), a SET LOCAL, first in each
 * transaction instead (ADR-014).
 *
 * Thread-safety: immutable; the connection it acts on is one session,
 * used by one request at a time (ADR-005).
 *
 * Side effects: runs one statement on the connection per transition and
 * logs it at debug level.
 *
 * Example:
 *
 * ```php
 * // illustrative: needs a PostgreSQL server and the application's kariricode/database Connection
 * use KaririCode\Tenancy\Core\Registry\TenantRegistry;
 * use KaririCode\Tenancy\Core\Scope\DatabaseScope;
 * use KaririCode\Tenancy\Integration\DatabaseConnectionHook;
 *
 * $hook = new DatabaseConnectionHook($connection, new DatabaseScope());
 * $registry = new TenantRegistry(hooks: [$hook]);
 *
 * // SET search_path on activation, reset on release
 * $registry->run($acme, static fn (): array => $connection->executeQuery('SELECT * FROM invoices')
 *     ->fetchAllAssociative());
 * ```
 *
 * References: ADR-005; ADR-010; ADR-014; PostgreSQL 16, set_config()
 * (§9.28.1) and RESET.
 *
 * @see https://www.postgresql.org/docs/16/functions-admin.html#FUNCTIONS-ADMIN-SET
 *
 * @api
 */
final readonly class DatabaseConnectionHook implements TenantLifecycleHook
{
    public function __construct(
        private Connection $connection,
        private DatabaseScope $scope,
        private LoggerInterface $logger = new NullLogger(),
    ) {}

    #[\Override]
    public function onTenantActivated(TenantContext $context): void
    {
        match ($this->scope->strategy) {
            DatabaseIsolationStrategy::SchemaSearchPath => $this->connection->executeStatement($this->scope->searchPathSql($context)),
            DatabaseIsolationStrategy::RlsParameter => $this->connection->executeQuery('SELECT set_config(?, ?, false)', [$this->scope->rlsParameter, $context->id->value]),
            DatabaseIsolationStrategy::QueryCondition => null,
        };

        $this->logger->debug('Database session confined to the tenant', ['strategy' => $this->scope->strategy->value, 'tenant_id' => $context->id->value]);
    }

    #[\Override]
    public function onTenantDeactivated(TenantContext $previous): void
    {
        match ($this->scope->strategy) {
            DatabaseIsolationStrategy::SchemaSearchPath => $this->connection->executeStatement('RESET search_path'),
            DatabaseIsolationStrategy::RlsParameter => $this->connection->executeQuery("SELECT set_config(?, '', false)", [$this->scope->rlsParameter]),
            DatabaseIsolationStrategy::QueryCondition => null,
        };

        $this->logger->debug('Database session released by the tenant', ['strategy' => $this->scope->strategy->value, 'tenant_id' => $previous->id->value]);
    }
}
