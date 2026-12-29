# ADR-002: Tenant Resolution as a Chain of Resolvers

## Status

Accepted — V4.0.0; amended 2026-12-06 (4.2.0) and 2026-12-28 (5.3.0, an exception to Specification §32.3)

## Date

2026-03-07

## Context

Applications identify the tenant of a request in different places: a
header set by a gateway, a claim of the bearer token, the subdomain, a
path segment. Some accept more than one, in an order that matters,
because the sources differ in how easily a client can forge them.

### Prior Art

- spatie/laravel-multitenancy `TenantFinder` (one finder per
  application).
- stancl/tenancy identification middleware (one per strategy, stacked
  by the application).
- Gamma et al. (1994), Chain of Responsibility.

## Decision

- `Contract\TenantResolver::resolve()` reads one part of a request and
  returns a `ResolutionResult`: found, with the raw identifier, or
  unresolved, with the reason. Resolvers never throw; a malformed
  request is unresolved.
- `ChainTenantResolver` asks its resolvers in the order given; the first
  found result wins. When none finds a tenant, the unresolved result
  carries every reason, joined by ` | `, and the last strategy.
- The order is the application's security decision; the default chain
  puts the verified token's claim before a header any client can set.
- Resolvers are stateless and shared.

### Amendment 2026-12-06 (4.2.0)

- The chain is immutable: it takes its resolvers in the constructor and
  refuses an empty list (9240); `add()` and `fromResolvers()` are gone.
  A shared service changed after boot is the state Spec V4.3.3 §12
  forbids.
- Traces and log entries name the source or the reason, never a value
  from the request. They reach logs and exception messages, and a
  client that sends a credential in the tenant header by mistake must
  not find it there.
- A header sent more than once is not resolved: a proxy may append its
  value after the client's, and letting the first win would trust the
  client. The bearer scheme is matched without regard to case (RFC 9110
  §11.1), the payload is read as strict base64url and must be a JSON
  object (RFC 7519 §7.2). Host labels count without a trailing dot, so
  `example.com.` no longer yields `example`.
- Resolver constructors check their settings (an empty header or claim
  name, a base domain of no labels, a path index out of range) and throw
  `ConfigurationException` (9240).

### Amendment 2026-12-28 (5.3.0)

`SubdomainTenantResolver` gives no tenant for an IP address with a trailing
dot, or for a host whose first label is empty. Up to 5.2.2 it gave `10` for
`10.0.0.7.` and an empty identifier for `.example.com`, and neither names a
tenant. The next resolver of the chain runs, or the request is refused with
9201. Specification §32.3 lets no release within a major version refuse what an
earlier one accepted. This is an exception that the package makes itself, to
correct a wrong result. The CHANGELOG and the README name it.

## Consequences

### Positive

- One extension point for every strategy; the order is explicit.
- Resolution failures explain themselves without leaking request data.

### Negative

- A request matched by no resolver costs one attempt per resolver.

## Alternatives Considered

- **One configured strategy:** cannot serve an API (header or token) and
  a web front (subdomain) from one application.
- **Resolvers that throw:** the chain could not move on, and every
  failure would need its own code.

## References

- SPEC-001 §5; ADR-004 (identifier mapping); ADR-008 (messages).
- RFC 9110 §5.3 and §11.1; RFC 7519 §7.2; RFC 6750 §2.1.
