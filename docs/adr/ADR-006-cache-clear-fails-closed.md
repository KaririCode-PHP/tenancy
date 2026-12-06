# ADR-006: Cache clear() Fails Closed in Tenant Scope

## Status

Accepted — 2026-09-29 (4.0.1)

## Date

2026-09-29

## Context

`CacheTenantBridge` prefixes every key with the tenant's keyspace, but
PSR-16's `clear()` has no key: delegating it flushes the whole store,
so any tenant could evict every other tenant's entries (T-17). PSR-16
cannot flush one prefix.

### Prior Art

- Laravel's `Cache::flush()` ignores the configured prefix and flushes
  the store; tagged caches are the documented way around it.

## Decision

- With a tenant bound, `clear()` returns false (PSR-16's failure),
  logs a warning with the tenant id and leaves every entry in place.
- With no tenant bound (landlord code, a console command), `clear()`
  flushes the store.
- `setMultiple()` checks every key before writing anything and throws
  the PSR-16 `InvalidArgumentException` (9221) for a key that is
  neither a string nor an integer, instead of casting it (T-19).
- `getMultiple()` answers every requested key under the caller's own
  key, with the default when the inner cache omits one (T-03, T-20).

## Consequences

### Positive

- No tenant can evict another.
- PSR-16 callers get the behaviour the standard defines.

### Negative

- A tenant cannot flush its own entries; delete them by key, or flush
  from landlord code.

## Alternatives Considered

- **Track every key a tenant writes and delete them on `clear()`:**
  unbounded bookkeeping in the cache.
- **Flush anyway:** the eviction this ADR closes.

## References

- PSR-16 §1.4 (keys) and §2 (exceptions).
- SPEC-001 §9.6; ADR-003.
