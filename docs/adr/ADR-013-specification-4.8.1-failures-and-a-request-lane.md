# ADR-013: Specification 4.8.1: One Rule per Named Constructor, Typed Failure Data, a Request Lane

## Status

Accepted — V5.1.0; amends ADR-008 (codes and families stay as it set them) and ADR-012 (the Validation base of `TenantNotActiveException` stays until 6.0.0)

## Date

2026-12-17

## Context

KaririCode Specification 4.8.1 gives a failure class its shape (§8.4,
E-073, E-074): one named constructor per rule, none taking its text or a
part of it from its caller; what a handler needs in typed properties; the
exception built at the line that finds the fault; a private constructor,
or, where a class inherited the public constructor of its
`kariricode/exception` base, one declared `@deprecated <version> Private in
<next major>` in the next minor release (`kariricode/exception` ADR-006).
A name that a vendor interface imposes is recorded (§18, E-089); an inline
override of an analyser names the tool limitation beside it (E-077); a
test carries `#[Test]` and no `test` prefix (§19.8, E-091); and a
component on the request path declares instruction lanes that read what
they produce (§13.4, E-078, E-094).

5.0.0 had three named constructors that took a text:
`ConfigurationException::invalidOption($option, $constraint)`, called with
fifteen constraints by the configuration, the resolvers and the scopes;
`invalidBinding($id, $expected, $actual)`, whose `$actual` was either a type
or the words "not bound"; and
`InvalidTenantContextException::invalidSchemaName($id, $constraint)`, fed by
a helper of `TenantContext` that returned the text of the rule.
`TenantResolutionException::notResolved($trace)` wrote the resolution trace
into its message. `TenancyConfiguration` built two exceptions before it
knew whether to throw them, and threw them from closures. Every exception
inherited the public constructor of its base, and only
`TenantLifecycleException` carried typed data. Two inline overrides named
no tool, one test had a `test` prefix, and the middleware had no lane.

ADR-012 planned to drop the Validation base of `TenantNotActiveException`
in 5.0.0; 5.0.0 moved namespaces only (§31), and the base is still there.

## Decision

1. **One rule per named constructor.** `ConfigurationException` gains
   `optionUnknown()`, `strategyUnknown()`, `resolversNotAList()`,
   `optionNotAString()`, `optionNotAnInteger()`, `hooksNotAListOfIds()`,
   `headerNameEmpty()`, `jwtClaimEmpty()`, `subdomainBasePartsBelowOne()`,
   `pathSegmentBelowOne()`, `pathSegmentBelowTwo()`, `pathPrefixEmpty()`,
   `resolverChainEmpty()`, `rlsParameterMalformed()`,
   `cacheSeparatorInvalid()`, `bindingMissing()` and
   `bindingOfAnotherType()`; `InvalidTenantContextException` gains
   `schemaNameEmpty()`, `schemaNameWithNulByte()` and
   `schemaNameTooLong()`. Messages keep their 5.0.0 wording. Every call site
   throws them where it finds the fault; `TenantContext` checks the schema
   name in its constructor, and the helper that returned the text goes.
   `invalidOption()`, `invalidBinding()` and `invalidSchemaName()` are
   deprecated until 6.0.0 and keep their 5.0.0 behaviour.
2. **The resolution trace is data.** `notResolved($trace)` keeps its
   signature; its message states the rule ("No resolver identified a
   tenant.") and the trace, names of the configuration and why each
   resolver declined, moves to `$trace`. Messages are not part of the
   compatibility promise (§32.3), and `TenantMiddleware` never sent the
   message to the client.
3. **Typed failure data**, `public private(set)`, set after `new self`:
   `$tenantId` (`TenantNotFoundException`, `TenantNotActiveException`,
   `InvalidTenantContextException`, `TenantLifecycleException`), `$status`,
   `$strategy`, `$trace`, `$resolvedId` and `$loadedId`, `$scope` and
   `$givenType`, and, in `ConfigurationException`, `$option`, `$serviceId`,
   `$expectedType` and `$givenType`.
4. **Constructors.** The nine exceptions declare the public constructor
   they inherited, `@deprecated 5.1.0 Private in 6.0.0`.
5. **Imposed name.** `CacheTenantBridge::setMultiple` keeps its name:
   PSR-16 names it and has it return `bool`. The conformance suite records
   why (E-089).
6. **Inline overrides.** Removing both was tried: each still hides a Psalm
   error and names the limitation (`MixedAssignment` for any mixed value).
7. **A request lane.** `tenancy-resolve` sends 1,000 requests per pass,
   alternating two tenants, through `TenantMiddleware` with the header
   resolver, the UUID check, a loader in memory, the status check and the
   binding that releases the previous tenant; the handler reads the bound
   tenant, and the lane fails when the count of answers for the right
   tenant differs. It disables the cycle collector. Instructions per steady
   pass on PHP 8.4.28, `tools/quality/devkit-instructions.json`:

   | Mode | 5.1.0 (baseline) | 5.0.0, same lane |
   |---|---|---|
   | opcache | 23,684,092 | 23,684,092 |
   | jit | 15,855,561 | 15,855,561 |

   The runs set `opcache.file_update_protection=0` through
   `PHP_INI_SCAN_DIR`: with its default of 2 seconds, Devkit 1.9.0 can count
   about 240,000 more instructions in the first lane of a run.
8. **What waits for 6.0.0.** A class for each failure
   (`ExceptionShapeTest` lists `ConfigurationException`,
   `InvalidTenantContextException`, `TenantLifecycleException` and
   `TenantResolutionException`, which carry several codes), the private
   constructors, the removal of the deprecated named constructors, and the
   Validation base of `TenantNotActiveException`, which ADR-012 planned for
   5.0.0.

## Consequences

- A handler reads the tenant, the status, the option, the container entry
  and the types from typed properties, and the resolution trace from
  `$trace`.
- A 5.0 caller of `new` on the nine exceptions and of the deprecated named
  constructors keeps working until 6.0.0.
- `composer perf-cachegrind` gates the cost of a request through the
  middleware, about 24,000 instructions with OPcache, where Valgrind is
  installed.

## Alternatives Considered

1. **Keep the trace in the message of `notResolved()`** — rejected: the
   caller would write part of the message (§8.4).
2. **Drop the Validation base of `TenantNotActiveException` now** —
   rejected: `catch (Validation)` blocks of 5.x users would stop catching
   it in a minor release (§32.3).
3. **Private constructors in 5.1.0** — rejected: `new` on the nine
   classes would break inside 5.x (§32.3).

## References

- KaririCode Specification 4.8.1 §8.4, §13.3, §13.4, §18, §19.8, §31,
  §32.3; errata E-047, E-073, E-074, E-077, E-078, E-089, E-091, E-094
- `kariricode/exception` SPEC-001 §2.3 and §4; its ADR-006
- ADR-002, ADR-006, ADR-007, ADR-008, ADR-012
