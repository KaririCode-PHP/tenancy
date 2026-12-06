# ADR-005: Tenant Lifecycle Hooks on the Registry

## Status

Accepted — 2026-09-29 (4.0.1), supersedes `TenantAware`; amended
2026-12-06 (4.2.0)

## Date

2026-09-29

## Context

`TenantAware::setTenantContext()` was push-only and called by one
writer, `ResolveTenant`. A service that had to follow tenant switches
(set `search_path` on a pooled connection, pick a tenant's connection,
drop a memo) learned of activations but never of releases, and the
worker sandbox and queue jobs changed the registry without calling it at
all: state derived from the push survived into the next request (T-16).

### Prior Art

- spatie/laravel-multitenancy `SwitchTenantTask` (`makeCurrent()` /
  `forgetCurrent()`; the previous tenant is forgotten before the next is
  made current).
- stancl/tenancy bootstrappers (`bootstrap()` / `revert()`).

## Decision

`Contract\TenantLifecycleHook` replaces `TenantAware`:

```php
interface TenantLifecycleHook
{
    public function onTenantActivated(TenantContext $context): void;
    public function onTenantDeactivated(TenantContext $previous): void;
}
```

Hooks belong to `TenantRegistry`, so every writer (middleware, sandbox,
job) triggers the same transitions:

| Operation | Sequence | On failure |
|---|---|---|
| `set($context)` | release the previous tenant, bind, activate hooks in order | hooks already activated are deactivated in reverse, nothing stays bound, 9211 with every failure |
| `clear()` | unbind, deactivate hooks in reverse | the other hooks still run, nothing is bound, 9212 with every failure |

Each `onTenantActivated()` that returns is matched by exactly one
`onTenantDeactivated()`, which receives the released context, so hooks
keep no tenant. Hooks never call `set()` or `clear()`.

### Amendment 2026-12-06 (4.2.0)

- Hooks are given to the registry's constructor; `addLifecycleHook()`
  is gone (a shared service changed after boot, Spec V4.3.3 §12). The
  provider builds the registry with the hooks listed in the `hooks`
  option.
- The registry remembers which tenant its hooks are activated for. The
  binding lives in the ContextStorage (ADR-009), which a queue clears
  between jobs and a runtime after a request; the hooks act on
  process-wide resources, so the next `set()` or `clear()` still
  deactivates them.
- `run($context, $work)` binds a tenant for one unit of work (a job, a
  command) and restores the previous binding afterwards, even when the
  work throws.
- Hooks assume one request at a time per process: they change resources
  every request of the process shares. kariricode/runtime serves
  requests that way (its ADR-006).
- `DatabaseConnectionHook` (ADR-010) ports the 4.1.0 draft's
  `DatabaseConnectionBridge` as a hook.

## Consequences

### Positive

- Symmetric on every path: HTTP, worker sandbox, queue.
- A half-activated tenant is never bound.
- 9212 surfaces through the runtime's sandbox, so a worker whose
  resources may be stale is recycled.

### Negative

- Hooks run on every request and must stay cheap.
- Hooks are not for runtimes that interleave requests in one process.

## Alternatives Considered

- **Add a release method to `TenantAware`:** still one writer notifies;
  the sandbox and queue paths stay asymmetric.
- **PSR-14 events:** a dependency, no rollback, no guaranteed order.
- **Keep the hook state per request:** the resources the hooks change
  (a connection's session) are per process.

## References

- SPEC-001 §5 and §6; ADR-001; ADR-009; ADR-010.
