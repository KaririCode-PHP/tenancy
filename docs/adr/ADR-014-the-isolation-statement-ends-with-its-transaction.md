# ADR-014: The Isolation Statement Ends With Its Transaction

## Status

Accepted — V5.3.0; an exception to the compatibility promise (Specification §32.3), for security; amends ADR-010 (its advice for transaction-mode poolers) and ADR-003 (what `isolationSql()` returns)

## Date

2026-12-28

## Context

ADR-010 says that behind a transaction-mode pooler, where sessions are
shared, an application runs `OrmTenantBridge`'s `SET LOCAL` inside each
transaction instead of using `DatabaseConnectionHook`. That was true for
`RlsParameter` only. For `SchemaSearchPath`, the default strategy,
`DatabaseScope::isolationSql()` returned `searchPathSql()`, a session-level
`SET search_path`, and the bridge handed it out as the statement of the
transaction. After the commit the connection kept the tenant's schema for
whoever used it next.

PostgreSQL ends a `SET LOCAL` with its transaction, whether it commits or
rolls back. Outside a transaction `SET LOCAL` has no effect: the server
gives a warning, and the queries that follow run without the tenant.

### Prior Art

- PostgreSQL 16, `SET`: the difference between `SET SESSION` and `SET LOCAL`.
- PgBouncer: in transaction pooling, a `SET` of a client is not kept apart
  from the other clients of the server connection.

## Decision

Two kinds of statement, by how long they last:

| Method | SchemaSearchPath | RlsParameter | Lasts until |
|---|---|---|---|
| `isolationSql()`, `apply()`, `OrmTenantBridge::isolationStatement()` | `SET LOCAL search_path TO "{schema}"` | `SET LOCAL {parameter} = '{id}'` | the transaction ends |
| `searchPathSql()`, for `DatabaseConnectionHook` | `SET search_path TO "{schema}"` | not used | `RESET search_path` |

- Behind a transaction-mode pooler, both PostgreSQL strategies work with
  `isolationStatement()` run first in each transaction; the hook is not used.
- `DatabaseConnectionHook` does not change: it sets the session and resets
  it on release.
- This breaks a caller that runs the statement outside a transaction.
  Specification §32.3 does not name the text of a returned statement, but the
  promise is made to such a caller. So the package calls the change an exception
  of its own, for security, and the CHANGELOG and the README name it.
- `DatabaseScopeTest::theIsolationStatementEndsWithItsTransaction`, in the
  `fail-closed` group, holds the property for both strategies.

## Consequences

### Positive

- A connection keeps no tenant after a transaction, whatever the strategy.
- The advice of ADR-010 is true for both PostgreSQL strategies.

### Negative

- An application that ran the statement of `SchemaSearchPath` outside a
  transaction no longer selects the tenant's schema that way. It must open a
  transaction, or use `DatabaseConnectionHook`. The library cannot see
  whether a transaction is open, so it cannot report this.

## Alternatives Considered

- **Document the session-level statement and forbid the strategy behind a
  pooler:** the default strategy would stay unsafe for a reader who follows
  the method's name.
- **A second statement that resets the path:** the application would have to
  run it after every commit and every rollback, and one missed call keeps
  the tenant on the connection.
- **A new method beside the old one:** the unsafe one would stay the default.

## References

- ADR-003; ADR-005; ADR-010; SPEC-001 §9.1 and §9.6.
- PostgreSQL 16, `SET`: https://www.postgresql.org/docs/16/sql-set.html
- PgBouncer features: https://www.pgbouncer.org/features.html
