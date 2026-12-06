# ADR-009: The Request's Tenant in the ContextStorage

## Status

Accepted — V4.2.0

## Date

2026-12-06

## Context

4.0.1 held the tenant in `TenantRegistry`, a mutable singleton. Spec
V4.3.3 §12 forbids shared mutable service state and asks that request
context (tenant, trace, principal) live behind kariricode/contract's
`ContextStorage`, which keeps one context per request, coroutine or
fiber, and which the runtime clears when a request ends;
kariricode/contract ADR-005 names tenancy as a consumer. The registry
also drives the lifecycle hooks, which change process-wide resources
such as a pooled connection's session.

### Prior Art

- kariricode/authenticator `ContextPublishingAuthenticator` (the
  identity in `ContextStorage`).
- kariricode/orm 4.x keeps its tenant in a `ContextStorage` slot of its
  own, emptied by storing an empty value.
- kariricode/queue clears the `ContextStorage` after each job.

## Decision

- The registry stores the tenant in the slot `CurrentTenant`, a value
  that holds a `TenantContext` or none. A slot holds an object of its
  type and cannot be emptied alone, so releasing the tenant stores an
  empty `CurrentTenant` instead of clearing the storage, which would
  drop the identity and trace other components keep there.
- The registry takes the application's `ContextStorage` (the runtime's,
  in a worker), otherwise a `ProcessContextStorage`: one context for the
  process, right under PHP-FPM and in a worker that serves one request
  at a time and releases the tenant after each.
- The registry also remembers which tenant its hooks are activated for.
  That record is the state of process-wide resources, not of the
  request, so a storage cleared from outside (a queue between jobs, a
  runtime after a request) does not strand activated hooks: the next
  `set()` or `clear()` deactivates them.
- `ResolveTenant`, the chain, the scopes and the bridges are `final
  readonly`; the only mutable state is the hook record, the fallback
  storage and the container the provider keeps from `register()` for
  `boot()`, which the conformance suite checks.

## Consequences

### Positive

- Bindings follow the runtime's context: with a storage per coroutine
  or fiber, the bridges read each request's own tenant.
- A runtime or queue that clears the storage leaves no tenant behind.

### Negative

- Lifecycle hooks still act on process-wide resources, so they assume
  one request at a time per process (ADR-005).
- Readers outside the package ask for `CurrentTenant::class`, a type of
  this package; the contract has no tenant type.

## Alternatives Considered

- **Keep the mutable singleton (4.0.1):** the state §12 forbids, and
  wrong under a runtime that interleaves requests.
- **Store the `TenantContext` itself in the slot:** a slot cannot be
  emptied, so a released tenant would stay readable until the storage
  is cleared.
- **Clear the whole storage on release:** drops the identity and trace
  of the same request.

## References

- Spec V4.3.3 §12; kariricode/contract ADR-005 and SPEC-001 §8.5.
- ADR-001; ADR-005.
