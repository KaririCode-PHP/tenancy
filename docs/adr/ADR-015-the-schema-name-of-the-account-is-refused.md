# ADR-015: The Schema Name `$user` Is Refused

## Status

Accepted — V5.3.0; an exception to Specification §32.3, for security; amends ADR-003 (the schema names that `TenantContext` refuses)

## Date

2026-12-28

## Context

`TenantContext` checks the schema name when the context is built, so that a
name that cannot isolate a tenant never reaches a statement. Up to 5.2.2 it
refused an empty name, a NUL byte and a name over 63 bytes.

One more name does not isolate. In a `search_path`, PostgreSQL reads `$user` as
the schema named after the account of the session, and quoting it as an
identifier does not change that. A tenant with this schema name therefore had
no schema of its own: it worked in the schema of the account, or in none when
the account has no such schema.

### Prior Art

- PostgreSQL 16, `search_path`: `$user` stands for the schema with the name
  that `CURRENT_USER` returns, and is ignored when there is no such schema.
- kariricode/database, ADR-019: `TenancyMiddleware` refuses the same name from
  5.2.0 on.

## Decision

`TenantContext` refuses the schema name `$user` with
`InvalidTenantContextException::schemaNameOfTheAccount()` (9222), before
anything is bound. The comparison is exact: `DatabaseScope` quotes the name, and
PostgreSQL does not change the case of a quoted name, so `$USER` and
`tenant_$user` are ordinary names.

Specification §32.3 lets no release within a major version refuse what an
earlier one accepted, and it knows no exception for security. This is an
exception that the package makes itself. The CHANGELOG and the README name it.

Names that begin with `pg_` are not refused. PostgreSQL keeps them for itself and
creates no schema with such a name, so no tenant can have one of its own. A
context that gives one all the same does not isolate its tenant: `pg_temp`, for
example, is the temporary schema of the session, which all tenants on the same
connection share. This limit is older than 5.3.0. The README and SPEC-001 §11
(L-10) name it, and a later major version can refuse these names.

## Consequences

### Positive

- A tenant works in the schema of the account only when its context names that
  schema.
- This package and kariricode/database refuse the same name.

### Negative

- An application that gave a tenant this name to use the schema of the account
  gets 9222 when its loader builds the context. It gives the context the name
  of that schema instead.

## Alternatives Considered

- **Refuse the name in `DatabaseScope`:** the tenant would be bound first, and
  the failure would come with the first statement.
- **Escape the name:** PostgreSQL has no spelling that turns the meaning off.
- **Document it and refuse it in 6.0.0:** until then such a tenant would go on
  working in a schema that is not its own.

## References

- ADR-003; SPEC-001 §9.1; KaririCode Specification 4.11.0 §32.3.
- kariricode/database, ADR-019: inputs refused since 5.2.
- PostgreSQL 16, `search_path`: https://www.postgresql.org/docs/16/runtime-config-client.html#GUC-SEARCH-PATH
