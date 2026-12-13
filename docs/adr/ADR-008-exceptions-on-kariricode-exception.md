# ADR-008: Exceptions on kariricode/exception, Block TN 9200–9299

## Status

Accepted — V4.2.0

## Date

2026-12-06

## Context

4.0.1 threw one `TenancyException extends \RuntimeException` with
`TN-92xx` codes, plus SPL exceptions for configuration mistakes
(`InvalidArgumentException`, `LogicException`). Spec V4.3.3 §8.4 asks
every exception to belong to one kariricode/contract family and to carry
a code from the component's block; kariricode/exception provides the
bases. Messages also repeated request values: 9200 quoted the raw header
value, so a credential sent in the tenant header by mistake reached the
logs, and 9201's trace quoted hosts and paths.

### Prior Art

- kariricode/mapper ADR-004, kariricode/runtime and kariricode/queue:
  a code enum implementing `ErrorCode`, one marker interface, concrete
  exceptions on the kariricode/exception bases.

## Decision

- `Exception\TenancyCode` holds every code of block TN 9200–9299,
  claimed in kariricode/exception's CODE-BLOCKS.md: 9200–9209
  identification, 9210–9219 the registry and its hooks, 9220–9229 scopes
  and isolation data, 9230–9239 the loader, 9240–9249 configuration. The
  4.0.1 numbers are kept; 9230 (no loader) is no longer used.
- `Exception\TenancyException` is the marker every exception implements;
  each concrete exception extends one kariricode/exception base, and so
  belongs to one family:

| Exception | Codes | Family |
|---|---|---|
| `TenantResolutionException` | 9200, 9201 | Protocol |
| `TenantNotFoundException` | 9202 | NotFound |
| `TenantNotActiveException` | 9203 | Validation |
| `TenantLifecycleException` | 9210–9212 | Runtime |
| `UnsupportedSubjectException` | 9220 | Validation |
| `InvalidCacheKeyException` | 9221 | Validation, and PSR-16 `InvalidArgumentException` |
| `InvalidTenantContextException` | 9222, 9223 | Validation |
| `TenantLoaderException` | 9231 | Runtime |
| `ConfigurationException` | 9240–9242 | Configuration |

- An inactive tenant is a Validation failure: the identifier is well
  formed and known, but the tenant's state rejects the request. An edge
  that maps families answers 422; `TenantMiddleware` answers 403.
  (Amended in 4.3.0 by ADR-012: the exception also implements
  PermissionDenied, which every edge answers 403.)
- Messages name tenant ids, statuses, options, classes and types, and
  never a value from the request; kariricode/exception neutralises
  control characters in them.

## Consequences

### Positive

- An edge answers by family without knowing the package; logs carry
  `[TN_9201]`-style codes like every component's.
- Request data stays out of logs.

### Negative

- Nine exception classes instead of one.

## Alternatives Considered

- **One exception class with codes:** cannot belong to more than one
  family.
- **Quote the raw identifier for debugging:** any value a client sends,
  a credential included, would reach the logs.

## References

- Spec V4.3.3 §8.4; kariricode/contract ADR-005; kariricode/exception
  CODE-BLOCKS.md and ADR-002.
- OWASP ASVS 5.0 V16.2.5; CWE-532.
