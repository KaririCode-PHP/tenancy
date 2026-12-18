# ADR-012: An Inactive Tenant Is PermissionDenied

## Status

Accepted — V4.3.0; amends ADR-008 (the family of `TenantNotActiveException`); amended by ADR-013 (the Validation base stays until 6.0.0)

## Date

2026-12-12

## Context

ADR-008 made `TenantNotActiveException` (9203) a Validation failure: the
identifier is well formed and known, but the tenant's state rejects the
request. `TenantMiddleware` answers it 403, while an edge that maps families
answers a Validation failure 422.

[KaririCode Specification ADR-001](https://github.com/KaririCode-PHP/specification/blob/main/adr/ADR-001-protocol-agnostic-error-model.md)
classifies a failure once and encodes it per protocol. kariricode/contract
2.14 adds `PermissionDenied`: HTTP 403, gRPC PERMISSION_DENIED, CLI 77. A
suspended, provisioning or terminated tenant is that case: nothing in the
request is wrong, and the caller may not use the tenant now. Thrown from a
job, a gRPC service or a GraphQL resolver, the exception answered 422 or
INVALID_ARGUMENT and told the caller to correct a request that was correct.

A family is part of the API (Specification 4.6 §32.3): a `catch
(Validation)` written for 4.x must keep catching the exception within the
major version.

## Decision

- `TenantNotActiveException` implements `PermissionDenied` of
  kariricode/contract, and keeps the Validation family (its base) until
  5.0.0. kariricode/exception's `Category::of()` reads PermissionDenied
  before Validation, so every edge that encodes by category answers 403 or
  PERMISSION_DENIED, as `TenantMiddleware` already does.
- The conformance suite allows the two families for this class only, and
  names them; every other exception keeps exactly one family.
- 5.0.0 removes the Validation base: the class then extends
  kariricode/exception's `PermissionDeniedException`.
- kariricode/contract `^2.14.1` and kariricode/exception `^2.1`.

## Consequences

- A suspended tenant gets the same answer from every protocol.
- Code, message and factory do not change.
- Until 5.0.0 the class has two families. A classifier that reads families
  in another order would choose Validation; kariricode/exception's
  `Category` is the classifier of the ecosystem, and it reads
  PermissionDenied first.

## Alternatives Considered

- **Switch to PermissionDenied in 4.3.0 alone.** Rejected: `catch
  (Validation)` blocks of 4.x users would stop catching it in a minor release.
- **Wait for 5.0.0.** Rejected: every edge keeps answering 422 until then.

## References

- KaririCode Specification ADR-001; kariricode/contract ADR-011;
  kariricode/exception ADR-005 (`Category`).
- Specification 4.6 §32.3 (compatibility promise).
- ADR-008 (exceptions on kariricode/exception).
