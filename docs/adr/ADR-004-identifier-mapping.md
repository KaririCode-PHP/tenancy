# ADR-004: Raw Identifiers Become Tenant Ids through a Mapper

## Status

Accepted — 2026-09-29 (4.0.1); amended 2026-12-06 (4.2.0)

## Date

2026-09-29

## Context

Header and token claim values are usually tenant ids (UUIDs), but a
subdomain label or a path slug is a name such as `acme`. The 4.0.0
draft turned every raw value into a `TenantId`, which accepts only a
canonical UUID, so the subdomain and path strategies always failed with
9200 (erratum T-05).

### Prior Art

- spatie/laravel-multitenancy `DomainTenantFinder` (looks the host up
  in the tenant store).
- stancl/tenancy domain and path identification (a domain table maps
  hosts to tenants).

## Decision

- Without a mapper, the raw value must be a canonical UUID
  (`TenantId::fromString()`, 9200 otherwise).
- With a mapper, the mapper decides for every strategy: it returns the
  `TenantId` of a raw identifier, or null when no tenant matches, which
  becomes `TenantNotFoundException` (9202). Labels such as `www` are
  tenants only if the mapper says so.
- The loader then reads the tenant by id, and its context must carry the
  id it was asked for (9231).

### Amendment 2026-12-06 (4.2.0): contracts instead of callables

The mapper and the loader were callables set on a shared
`ResolveTenant` after construction (`withIdentifierMapper()`,
`withLoader()`), and the provider never set a loader, so every request
through the container's middleware failed with 9230. They are now
contracts, `Contract\TenantIdentifierMapper::find()` and
`Contract\TenantLoader::find()`, both returning null for an unknown
identifier (Spec V4.3.3 E-036), given to `ResolveTenant`'s constructor;
the provider takes the application's bindings. 9230 is no longer used.

## Consequences

### Positive

- Slug strategies work, and the application decides what a slug means.
- The loader can never bind a tenant other than the one resolved.

### Negative

- Applications implement a small interface instead of passing a
  closure.

## Alternatives Considered

- **Accept any string as a tenant id:** a typo or an attacker's value
  would reach the tenant store as an id.
- **Resolve slugs inside the resolvers:** every resolver would need the
  tenant store.

## References

- SPEC-001 §5; ADR-002; Spec V4.3.3 §9.3 (E-036).
