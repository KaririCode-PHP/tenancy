# ADR-001: Worker-Mode Reset through the Runtime Sandbox

## Status

Accepted — V4.0.0; amended 2026-09-29 (4.0.1), 2026-12-06 (4.2.0) and 2026-12-28 (5.3.0)

## Date

2026-03-07

## Context

In a persistent worker (FrankenPHP worker mode, RoadRunner, Swoole) one
PHP process serves many requests. Unless the tenant is released after a
request, request N+1 runs with tenant N: its schema, its cache keyspace,
its log identity. kariricode/runtime isolates request state with
`RequestSandbox`, which calls `snapshot()` before and `restore()` after
every request on each registered service. Its registration is typed:

```php
RequestSandbox::register(string $id, Sandboxable $service): void
Sandboxable::snapshot(): SandboxSnapshot
Sandboxable::restore(SandboxSnapshot $snapshot): void
```

The package must also work without the runtime (PHP-FPM, other worker
loops), so it cannot require kariricode/runtime, which is not on
Packagist yet either.

### Prior Art

- kariricode/runtime README: "stateful registries (e.g. tenancy)
  implement `Sandboxable`".
- Laravel Octane and stancl/tenancy end tenancy on the runtime's
  request-terminated event; spatie/laravel-multitenancy forgets the
  current tenant the same way.

## Decision

Two classes with separate roles:

| Class | Role | Depends on the runtime |
|---|---|---|
| `Bridge\RuntimeTenantBridge` | `snapshot()` / `restore()` over the registry with the `TenantSnapshot` value, drivable by any worker loop | no |
| `Bridge\RuntimeSandboxAdapter` | implements `Sandboxable`, keeps the `TenantSnapshot` in `SandboxSnapshot::$state['tenant']`, delegates to the bridge | yes, loaded only when installed |

`TenancyServiceProvider::boot()` registers the adapter only when
`interface_exists(Sandboxable::class)` and the container has the
runtime's `RequestSandbox`. In a normal worker nothing is bound before
a request, so `restore()` releases the tenant, which deactivates the
lifecycle hooks (ADR-005). `restore()` fails closed: a snapshot the
adapter did not capture releases the tenant instead of binding unknown
data.

`TenantMiddleware` does not release the tenant when the handler returns:
a streamed response body may still read the cache or the database
through the bridges while it is emitted, after the middleware chain has
returned. The sandbox releases the tenant after the response.

### Amendment 2026-09-29 (4.0.1): a typed adapter

The 4.0.0 draft registered `RuntimeTenantBridge` itself as a duck-typed
`Sandboxable`; since `register()` is typed, the worker crashed at boot
with a `TypeError` whenever the runtime was installed (erratum T-01).
The adapter restores static verification. A second leak, bridges that
kept a pushed copy of the tenant the sandbox never cleared (T-02), is
closed by ADR-003.

### Amendment 2026-12-06 (4.2.0): stand-ins until the runtime is published

kariricode/runtime 4.0.5 is ready but not on Packagist, so it cannot be
a development dependency. `tests/bootstrap.php` loads stand-ins that
mirror the public contract of its 4.0.5 release (`Sandboxable`,
`SandboxSnapshot`, `RequestSandbox`, commit e427144) only while the
package is absent; PHPStan reads them through `bootstrapFiles`, Psalm as
stubs, Infection through its `bootstrap`. Once the runtime is on
Packagist it becomes a development dependency and the stand-ins go. The
binding itself now lives in the ContextStorage (ADR-009); the adapter
still releases it and its hooks.

### Amendment 2026-12-28: the published runtime replaces the stand-ins

kariricode/runtime is on Packagist, so it is a development dependency
(`^6.3`) and the stand-ins are gone, as the amendment above
planned and as Specification 4.9.0 (E-096) asks: no test copies a type
that another KaririCode package publishes. The suites, PHPStan, Psalm and
Infection read the released `Sandboxable`, `SandboxSnapshot` and
`RequestSandbox`; CI resolves 6.3.0 in its job with the lowest
dependencies. The package stays optional for applications.

## Consequences

### Positive

- Works with and without the runtime; no `TypeError` at boot.
- The seam is type-checked against the runtime's contract.
- Restoring is fail-closed.

### Negative

- One extra class.
- Until the runtime was published the suites checked the adapter against
  stand-ins, which had to track its contract (amendment of 2026-12-28).

## Alternatives Considered

- **Register the bridge itself (duck typing):** fails at boot against
  the typed `register()` (T-01).
- **Release the tenant in the middleware when the handler returns:**
  covers HTTP only, and a streamed body would read through the bridges
  with no tenant, the landlord's cache keyspace among them.
- **Depend on kariricode/runtime:** forces the runtime on PHP-FPM
  applications, and cannot be resolved from Packagist today.

## References

- kariricode/runtime ADR-002 (RequestSandbox) and ADR-006 (one request
  at a time per worker).
- SPEC-001 §6; ADR-003; ADR-005; ADR-009.
