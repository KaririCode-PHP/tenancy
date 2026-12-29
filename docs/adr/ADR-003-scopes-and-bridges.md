# ADR-003: Scopes Decide What, Bridges Decide Where

## Status

Accepted — V4.0.0; amended 2026-09-29 (4.0.1), 2026-12-06 (4.2.0) and 2026-12-28 (5.3.0, ADR-014 and ADR-015)

## Date

2026-03-07

## Context

Isolating a tenant touches three kinds of resources: database
connections and queries, cache keys, log entries. The transformation
(which statement, which prefix, which fields) is pure logic; reaching
the resource (a connection, a PSR-16 cache, a PSR-3 logger) depends on
packages the core should not require.

### Prior Art

- stancl/tenancy bootstrappers (database, cache, filesystem), each with
  its own `bootstrap()` and `revert()`.

## Decision

- A scope (`DatabaseScope`, `CacheScope`, `LogScope`) implements
  `Contract\TenantScope` and transforms a subject for a tenant context,
  with a typed method beside the generic `apply()`.
- A bridge (`OrmTenantBridge`, `CacheTenantBridge`, `LogTenantBridge`)
  gives a scope its subject and reads the tenant from the registry on
  every call. It names no type of the package it serves beyond PSR
  interfaces: `OrmTenantBridge` hands out a statement and a value.
- SQL identifiers are escaped in one place: `DatabaseScope` quotes the
  schema name, doubling embedded quotes, and checks the row-level
  security parameter as a custom PostgreSQL parameter.

### Amendment 2026-09-29 (4.0.1): the registry is the only source of the tenant

Bridges used to implement `TenantAware` and keep a pushed copy of the
tenant, which the worker sandbox never cleared: a landlord request after
tenant A ran with A's schema, cache keyspace and log identity (T-02).
Bridges now keep nothing and read the registry per call.

### Amendment 2026-12-06 (4.2.0)

- Scopes and bridges are `final readonly`; `DatabaseScope` exposes its
  strategy and parameter as properties, `isolationSql()` returns null
  for `QueryCondition` instead of throwing, and `searchPathSql()` gives
  the search_path statement whatever the strategy.
- The isolation data a scope uses is checked where it is built:
  `TenantContext` refuses an empty schema name, one with a NUL byte or
  longer than PostgreSQL's 63-byte identifier limit (the server cuts it,
  so two tenants whose names share 63 bytes would share a schema), and a
  cache prefix outside A-Z, a-z, 0-9, `_`, `.` and `-` (9222, 9223).
- The custom parameter must have two parts: PostgreSQL rejects a
  one-part name it does not know, and a one-part name it knows is a
  built-in parameter (checked on PostgreSQL 16).
- `DatabaseConnectionHook` (ADR-010) is the connection-level counterpart
  of `OrmTenantBridge`: a lifecycle hook, not a bridge read per call.

### Amendment 2026-12-28 (5.3.0)

ADR-015 adds the schema name `$user` to the ones that `TenantContext`
refuses. ADR-014 changes what `isolationSql()` returns.

## Consequences

### Positive

- Scopes are tested without any resource; bridges are thin.
- Releasing the tenant in the registry releases every bridge at once.

### Negative

- Bridges must be injected by class: binding PSR-16's `CacheInterface`
  or PSR-3's `LoggerInterface` to a bridge makes the provider wrap the
  bridge in itself.

## Alternatives Considered

- **Bridges that keep the tenant:** the leak of T-02.
- **One class per resource doing both:** the pure part could not be
  tested or reused without the resource.

## References

- SPEC-001 §3 and §9.1; ADR-005; ADR-009; ADR-010.
- PostgreSQL 16, §4.1.1 (identifiers) and §20.16 (customized options).
