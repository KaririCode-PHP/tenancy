# QD-V433-COMPLIANCE: kariricode/tenancy 4.2.0

- **Status: PASS** (automated gates)
- **Date:** 2026-12-06
- **Component:** kariricode/tenancy 4.2.0; kariricode/contract ^2.12 (2.12.1 locked), kariricode/exception ^2.0.3 (2.0.3 locked); psr/http-factory, psr/http-message, psr/http-server-handler, psr/http-server-middleware, psr/log, psr/simple-cache; kariricode/database ^4.4 and kariricode/runtime ^4.0.5 suggested
- **Standards:** KaririCode Spec V4.3.3 §29 (gates) and §32 (supply chain); ARFA 1.3 level 1 (Structural); OWASP ASVS 5.0 level 2
- **Authors:** Walmir Silva <walmir.silva@kariricode.org>

Every automated gate of §29.1 passes, locally (§1) and in CI: run
[47666218750](https://github.com/KaririCode-PHP/tenancy/actions/runs/47666218750)
passed the gates on PHP 8.4.28 and the suites on PHP 8.5.13 with the
lowest dependencies (kariricode/contract 2.12.0, kariricode/exception
2.0.2, psr/http-factory 1.1.0, psr/log 3.0.0, nyholm/psr7 1.8.2), at
`7291ebe`. The status turns FAIL if a gate fails. PASS covers the
automated gates (G1, G4, G5, G6); G3 needs a second reviewer (§8).
No score is assigned (E-006). This is the first quality record of the
package: the 4.0.1 tarball it is built on had its QA tools in
`require-dev`, no lock, no mutation testing and no CI, and the 4.1.0
draft whose `DatabaseConnectionBridge` it ports had none of the gates.

## 1. Gates (Spec V4.3.3 §29.1)

Measured locally on 2026-12-06 (§2).

| Gate | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Tests | `composer test` | all pass, no warning, notice, deprecation or risky test | 304 tests: unit 251, integration 20 (the provider's wiring, a request through the container's middleware, configuration failures at boot, a missing loader, a persistent worker serving a tenant and then a landlord request with `DatabaseConnectionHook`), conformance 33; the `fail-closed` group holds 54 of them | pass |
| Conformance | `composer test-conformance` | all pass | 33 tests: `ArfaConformanceTest` 30 (28 rules and 2 documentation checks, §3), `CodeBlockRegistryTest` 3 | pass |
| PHPStan | `composer phpstan` | level max on `src` and `tests`, strict and PHPUnit rules, cognitive complexity ≤ 15 | 0 errors | pass |
| Psalm | `composer psalm` | level 1 on `src`, no baseline | 0 errors; `#[\Override]` required; `NoInterfaceProperties` suppressed in `psalm.xml` (tool limitation, ADR-011); one `@psalm-suppress MixedAssignment` in `src`, on `CacheTenantBridge::setMultiple()`, whose PSR-16 values are opaque | pass |
| Coding standard | `composer cs-check` | PER-CS (E-045, E-046) | 0 of 82 files to fix | pass |
| Complexity | `composer complexity`, `composer phpstan` | cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4 per method of `src`; cognitive ≤ 15 (§13) | 134 methods; no accepted breach (empty baseline) | pass |
| Mutation | `composer mutation` | MSI ≥ 80 and covered-code MSI ≥ 80 (§19.4) | 491 mutants, all killed; MSI 100 %, covered-code MSI 100 %; mutation code coverage 100 % (§7) | pass |
| Security | `composer security` | valid manifest and lock, no advisory, no secret | manifest and lock valid; no advisories in the lock or in `.kcode/composer.lock`; `kcode secret:scan` 0 findings (self-test ok) | pass |

Line coverage of `src` by the unit and integration suites is 100 % (402
of 402 lines, 127 of 127 methods; PCOV); §29.1 sets no coverage budget,
mutation testing is the gate (§7).

`composer sbom` (`kcode sbom`) writes a CycloneDX 1.5 document with 8
runtime components (kariricode/contract 2.12.1, kariricode/exception
2.0.2 and the six PSR packages) and 113 development components (the
toolchain, kariricode/database 4.4.0, nyholm/psr7 1.8.3).

`DatabaseConnectionHook` was run end to end against PostgreSQL 16.15
through a kariricode/database 4.4.0 connection, as an unprivileged role,
on two tenant schemas and a table with a row-level security policy that
reads `app.tenant_id`: each tenant read only its own rows under both
strategies; after the release the search_path was the server's default
again (an unqualified tenant table no longer resolved) and the parameter
was empty, so the policy matched no row. On the same server,
`set_config(…, true)` outside a transaction, the 4.1.0 draft's call,
left the parameter empty for the next statement, and a schema name over
63 bytes was cut so that two names sharing 63 bytes reached one schema.

The README examples were run outside the repository as printed: the
quick start with the middleware, the slug mapper on a subdomain, a hook
with `run()`, `DatabaseConnectionHook` with row-level security against
PostgreSQL 16 (and activated again with the current tenant), the cache
and log bridges, the problem document, and the provider with
`fromConfig()` and the hook as a configured service. Each defect the
CHANGELOG lists as fixed was reproduced on the 4.0.1 tarball's or the
4.1.0 draft's code before it was written down.

## 2. Environment and Metadata

| Item | Value |
|---|---|
| Runtime | PHP 8.4.28 CLI, PCOV |
| Toolchain | KaririCode Devkit 1.3.1 with the root configs (ADR-011): PHPUnit 11.5.56, PHPStan 2.3.7 with phpstan-strict-rules 2.1.2 and phpstan-phpunit 2.1.4, Psalm 6.19.1, PHP-CS-Fixer 3.95.27, Infection 0.35.10, tomasvotruba/cognitive-complexity 1.2.0; `kcode complexity`, `kcode secret:scan` and `kcode sbom` from the devkit |
| Lock | `composer.lock` resolved from Packagist with a clean Composer home; no path repository |
| `require-dev` | kariricode/database ^4.4 (4.4.0), nyholm/psr7 ^1.8.2 (1.8.3): the packages the suites run against; no QA tool. psr/http-factory ^1.1 and nyholm/psr7 ^1.8.2 are the first releases without PHP 8.4's implicitly nullable parameter deprecations, which fail the suites |
| kariricode/runtime | not on Packagist: `RuntimeSandboxAdapter` is analysed and tested against stand-ins of its 4.0.5 contract, loaded only while the package is absent (ADR-001) |
| `extra.kariricode` (gate G4, errata E-044) | `arfa` 1.3 level 1, `asvs` 5.0 level 2, `spec` 4.3.3, `error-code-range` TN 9200–9299 |
| Error codes | `TenancyCode`, 15 codes in 9200–9242, prefix TN; the installed kariricode/exception 2.0.3, the lowest version allowed, lists the block as claimed, with its codes (§8) |

## 3. Conformance Rules (§29.2)

`ArfaConformanceTest` checks, on every source file unless noted:

| Rule | Reference |
|---|---|
| Every source file is strict and declares exactly one named type | §25, PSR-4 |
| Docblocks meet the five comment criteria (C1 summary; Preconditions, Thread-safety, Side effects, Example, References) | §17 |
| Section markers are 72 columns wide (sources and tests) | §25 |
| Concrete classes are final | §5 |
| Values (6 listed: `TenantId`, `TenantContext`, `ResolutionResult`, `CurrentTenant`, `TenantSnapshot`, `TenancyConfiguration`) are final readonly | §5.2 |
| Readonly classes declare no property hooks, nor `readonly` again inside | E-040 |
| Class constants are typed | §25 |
| Inheritance inside the package is at most two levels deep | §18 |
| No type keeps mutable static state | §5, §12 |
| Names and methods avoid the forbidden patterns (Interface suffix, Manager/Helper/Util, toArray/fromArray/jsonSerialize, magic accessors) | §18, E-001 |
| Public methods are not bare getters (no parameter) or setters (one parameter) | §18 |
| Regular expressions anchor the end with `\z`, never `$` | §24 |
| Call sites with three or more arguments name them (the printf family and calls of a callable the application supplies are exempt) | §30 |
| Contracts are interfaces (5) | §5, §31 |
| Enums are backed only with a written external contract: `TenantStatus`, `ResolutionStrategy`, `DatabaseIsolationStrategy`, `TenancyCode` | E-003 |
| Every directory is a namespace segment | PSR-4 |
| Error codes are unique and inside the reserved block | §8 |
| Exceptions are built only by their named constructors; nothing throws an uncoded exception | §8 |
| Every concrete exception belongs to exactly one contract family, implements the package marker and extends a kariricode/exception base | §8.4 |
| `composer.json` declares the ARFA, ASVS and Spec versions and the code range; the runtime requirements are exactly PHP, kariricode/contract, kariricode/exception and the six PSR packages; database and runtime are suggested; `require-dev` holds kariricode/database and nyholm/psr7 only | §29.3 G4, E-044, §31 |
| Namespaces from outside the package are imported only where they belong (ContextStorage by the registry and the provider, DI by the provider, the optional packages by `DatabaseConnectionHook`, `RuntimeSandboxAdapter` and the provider, each PSR interface where its protocol is handled, the exception bases by `Exception\`) | §31 |
| Resolvers (5) and scopes (3) are final readonly and implement their contract | §5.2, ADR-002, ADR-003 |
| Services keep no mutable state outside the documented exceptions: the registry's hook record, the fallback ContextStorage and the provider's container | §12, ADR-009 |
| Every PSR interface the sources import comes from a direct requirement | §31 (4.0.1 erratum T-07) |
| No duck typing or debugging calls (`method_exists`, `property_exists`, `is_callable`, `call_user_func`, `error_log`, dumps) | §30 |
| `object` parameters only where the ContextStorage contract takes one (`ProcessContextStorage::store()`) | §30 |
| `composer.json` exposes the eight quality gates | §29.1 |
| Supply chain is pinned: lock committed, CI actions by commit SHA | §32 |

Two further tests check the documentation: 11 ADRs with the seven
canonical sections, this record's status line, the SECURITY.md sections
and the CHANGELOG headings; and that the README, SECURITY.md,
CONTRIBUTING.md, the ADRs, the SPEC, this record and the sources cite
Spec V4.3.3.

`CodeBlockRegistryTest` checks that `TenancyCode` is a valid code table,
that the installed CODE-BLOCKS.md lists 9200–9299 under TN for this
package, as claimed or released, with no other row overlapping it, and
the documented sub-ranges.

## 4. Error Model (§8)

Every exception implements the marker `TenancyException`, which declares
`$errorCode` (ADR-008): `TenantResolutionException` (Protocol; 9200,
9201), `TenantNotFoundException` (NotFound; 9202),
`TenantNotActiveException` (Validation; 9203), `TenantLifecycleException`
(Runtime; 9210–9212, with `$failures`), `UnsupportedSubjectException`
(Validation; 9220), `InvalidCacheKeyException` (Validation and PSR-16
`InvalidArgumentException`; 9221), `InvalidTenantContextException`
(Validation; 9222, 9223), `TenantLoaderException` (Runtime; 9231) and
`ConfigurationException` (Configuration; 9240–9242). `getCode()` is the
`TenancyCode` number; messages start with `[TN_<code>]`, quote
identifiers, and never contain request values. `TenantMiddleware` maps
9200 and 9201 to 400, 9202 to 404, 9203 to 403 and every other code to
500, in RFC 9457 problem documents.

## 5. Security Controls (ASVS 5.0, level 2 declared)

| Control | Test |
|---|---|
| Cross-tenant controls: nothing bound when a step fails, the loader invariant, sessions reset on release, hooks released after an outside clear, the cache flush refused (V8.4.1) | `ResolveTenantTest`, `TenantRegistryTest`, `DatabaseConnectionHookTest`, `CacheTenantBridgeTest`, `TenancyServiceProviderTest::aPersistentWorkerNeverCarriesATenantIntoTheNextRequest` |
| Identifiers quoted, names checked, values bound (V1.2.4) | `DatabaseScopeTest`, `TenantContextTest`, `DatabaseConnectionHookTest` |
| Fail securely (V16.5.3) | the `fail-closed` group (54 tests) |
| Generic error messages (V16.5.1) | `TenantMiddlewareTest` |
| No request values in messages or traces (V16.2.5) | `ExceptionsTest`, `TenantIdTest`, the resolver tests |
| No shared mutable state (V15.4) | the conformance rules on static and service state |
| No secrets committed | `kcode secret:scan` and its self-test |

SECURITY.md keeps the threat model, the residual risks and the
supply-chain controls.

## 6. Judgment Calls

| Topic | Decision | Reason |
|---|---|---|
| Base | the 4.0.1 tarball, with the 4.1.0 draft's `DatabaseConnectionBridge` ported as a lifecycle hook | 4.0.1 is the hardened line (22 errata fixed, lifecycle hooks, fail-closed cache, boot-time validation); 4.1.0 is the unhardened 4.0.0 design plus the bridge (the maintainer's decision P8) |
| Version | 4.2.0, the first tag | above both tarball versions, 4.0.1 and 4.1.0, so neither number is reused for different code |
| Request context | the tenant in the kariricode/contract `ContextStorage`, slot `CurrentTenant` | Spec V4.3.3 §12; kariricode/contract ADR-005 names tenancy (ADR-009) |
| Hook state | the registry remembers which tenant its hooks are activated for | the hooks change process-wide resources; a storage cleared from outside must not strand them (ADR-009) |
| Loader and mapper | contracts returning null, given to the constructor | E-036; the 4.0.1 provider set no loader (ADR-004) |
| Configuration | a value given to the provider, unknown options refused | no silent downgrade; no dependency on the unpublished configurator (ADR-007) |
| Database hook | typed against kariricode/database's `Connection`; session-level statements reset on release; PostgreSQL only | the type the database package publishes for this use; checked on PostgreSQL 16 (ADR-010) |
| search_path | the tenant's schema only | the 4.0.1 statement; kariricode/database's `TenancyMiddleware` adds `public` when a session opens (SPEC-001 §11, L-5) |
| Inactive tenant | Validation family, 403 from the middleware | the identifier is valid and known, the state rejects it (ADR-008) |
| Response bodies | RFC 9457 problem documents | the standard form, as kariricode/rate-limiter answers |
| Middleware release | the tenant stays bound when the handler returns | a streamed body reads through the bridges after the chain returns; the sandbox releases it (ADR-001) |
| Runtime adapter | kept, checked against stand-ins | the runtime expects tenancy to implement `Sandboxable` and is not on Packagist (ADR-001) |
| Code block | TN 9200–9299, already listed for kariricode/tenancy; 4.0.1's numbers kept, 9230 unused | registry rule 4: a block keeps its owner |
| Toolchain | KaririCode Devkit 1.3.1; complexity, secret scan and SBOM from the devkit | the shared checks live in the devkit since 1.3.0 (ADR-011) |
| Psalm | `NoInterfaceProperties` suppressed | Psalm 6.19 does not model PHP 8.4 interface properties; PHPStan and PHP check them (ADR-011) |
| PER-CS 3.1 | checked with `@PER-CS3.0` | PHP-CS-Fixer 3.95 implements 3.0 (E-046) |

## 7. Mutation Testing

Infection 0.35.10 with `infection.json5`: every default mutator on
`src`, the unit and integration suites, only the test cases that cover
each mutant, a 5 s time-out, the suites' bootstrap for the runtime's
stand-ins. Timed-out and errored mutants count as detected.

| Run | Since the previous run | Mutants | Escaped | MSI | Covered-code MSI |
|---|---|---|---|---|---|
| 1 | first measurement | 492 | 2 | 99.59 % | 99.59 % |
| 2 | a test of a PSR-7 implementation that keeps the space around a header value; `SubdomainTenantResolver` no longer lower-cases the host, which PSR-7's `getHost()` already returns in lower case | 491 | 0 | 100 % | 100 % |

Run 2 is this record's.

## 8. Open Items

| # | Item | Closes when |
|---|---|---|
| 1 | G3: independent review for P0 findings | a second reviewer signs off |
| 2 | Closed 2026-12-06: kariricode/exception 2.0.3 lists TN 9200–9299 as claimed, with its codes; `composer.json` requires ^2.0.3, the lock holds 2.0.3, and `CodeBlockRegistryTest` requires the claim (the runs cited above used 2.0.2) | closed |
| 3 | kariricode/runtime on Packagist; the stand-ins replaced by a development dependency | the runtime 4.0.5 release is published |
| 4 | Release v4.2.0 and the Packagist submission | the maintainer tags the release and submits it |
