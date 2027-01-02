# ADR-010: DatabaseConnectionHook for kariricode/database Connections

## Status

Accepted — V4.2.0; amended by ADR-014 (transaction-mode poolers)

## Date

2026-12-06

## Context

The 4.1.0 draft added `DatabaseConnectionBridge`: on
`setTenantContext()` it ran the isolation statement on a connection,
which it reached by duck typing (`method_exists()` for
`executeQuery()`, `executeStatement()` and `getPlatform()`). Reproduced
on its code and on PostgreSQL 16:

- it kept a pushed copy of the tenant, and `reapplyIsolation()` after
  the registry was cleared applied the previous tenant again;
- nothing reset the connection when the tenant was released, so a
  pooled connection kept tenant A's search_path into the next request;
- the row-level security parameter was set with
  `set_config(…, true)`, which is transaction-local: outside a
  transaction it is gone before the next statement, so the policies saw
  no tenant.

4.0.1 replaced `TenantAware` with lifecycle hooks (ADR-005) but had no
connection-level counterpart. kariricode/database 4.4.0, on Packagist,
names tenancy among the consumers of its `Connection`.

### Prior Art

- spatie/laravel-multitenancy `SwitchTenantDatabaseTask`; stancl/tenancy
  `DatabaseTenancyBootstrapper` (switch on activation, revert on end).
- kariricode/database `TenancyMiddleware`: sets search_path when a
  session opens.

## Decision

`Bridge\DatabaseConnectionHook` implements `TenantLifecycleHook`, typed
against kariricode/database's `Contract\Connection`, a suggested
package:

| Strategy | Activation | Release |
|---|---|---|
| SchemaSearchPath | `SET search_path TO "{schema}"` (`DatabaseScope::searchPathSql()`) | `RESET search_path` |
| RlsParameter | `SELECT set_config(?, ?, false)` with the parameter and the tenant id bound | `SELECT set_config(?, '', false)` |
| QueryCondition | nothing | nothing |

- The parameter is set for the session (`false`), bound, not
  interpolated; after the release it is empty, so policies that read it
  match no tenant.
- The hook keeps no tenant; the registry hands it the context. After a
  reconnect, activate again with the current tenant, or let
  kariricode/database's `TenancyMiddleware` set the path when the
  session opens (it adds `public`).
- PostgreSQL only, like the strategies. With a transaction-mode pooler,
  sessions are shared: use `OrmTenantBridge`'s `SET LOCAL` inside each
  transaction.
- A release inside a transaction is accepted only when the tenant was
  activated in that transaction, at the same nesting level: then a rollback
  restores a session without a tenant. The activation writes the level in
  `kariricode_tenancy.activation_level`, a parameter local to the
  transaction, so another transaction of the same level does not have it. The
  level alone would not tell the two apart. Any other release resets the
  session, throws 9213, and the registry reports 9212. PostgreSQL has no name
  for a savepoint, so one that the application makes itself, or a second one
  of the same level, is not seen (SPEC-001 §11, L-6).
- Checked end to end on PostgreSQL 16.15 through kariricode/database
  4.4.0 (QD-V433 §1).

## Consequences

### Positive

- A pooled connection does not carry a tenant into the next request. When a
  transaction is open at the release that a rollback could use to bring the
  tenant back, the release fails (9213) and the worker is recycled.
- Typed against a published contract, checked by PHPStan and Psalm.

### Negative

- kariricode/database is a development dependency, for the type and the
  suites.

## Alternatives Considered

- **Keep the bridge and its duck typing:** the three defects above, and
  no static check.
- **A closure that runs SQL:** loses the type the database package
  publishes for exactly this use.
- **The platform's `getSetSchemaPathSql()`:** adds `public` on
  PostgreSQL and `USE` on MySQL, where nothing can undo the switch on
  release.

## References

- ADR-003; ADR-005; kariricode/database `Contract\Connection` and
  `Middleware\TenancyMiddleware`.
- PostgreSQL 16, `set_config()` (§9.28.1), `SET`, `RESET`.
