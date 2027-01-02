# Security Policy — kariricode/tenancy

Part of the KaririCode Framework. Security baseline: OWASP ASVS 5.0, target
level 2 (`extra.kariricode.asvs` in `composer.json`), KaririCode
Specification V4.11.0 §12, §20–§24 and §32.

## Policy boundaries

This policy covers official KaririCode releases and this repository's
published material. An upstream flaw is in scope even if first found in a
downstream application. Use synthetic data in reports; do not send credentials,
customer data, or production dumps.

Application teams review their integrations and operate their own deployments.
This policy does not offer incident response for third-party systems, a fixed
service level, or any additional warranty. It does not change the applicable
license, separate written agreements, or rights and obligations under
applicable law. This policy is not permission to test any system.

## Reporting a vulnerability

E-mail [security@kariricode.org](mailto:security@kariricode.org) with a description, the affected
version and a minimal reproduction. Do not open a public issue for
vulnerabilities.

## Risk-based remediation targets

For supported releases, a confirmed vulnerability in this package, in a runtime
dependency or in the tools that build a release is corrected within these
calendar days, counted from the day its severity is confirmed (ASVS 5.0 V15.1.1):

| Priority | Remediation target |
|---|---|
| Critical or actively exploited | Immediate triage; within 7 days |
| High | Within 30 days |
| Medium | Within 90 days |
| Low | Within 180 days |

They are targets, not guarantees. Specification §24.6 applies as well: a report is
acknowledged within 7 days and triaged within 14, in private, and disclosure is
coordinated. A stricter deadline of another policy comes first. An exception
records its reason, the mitigation, an owner and an expiry date.

## Supported Versions

| Version | Status |
|---|---|
| 5.x | Supported |
| < 5.0 | Not supported |
| The 4.0.1 tarball | Not supported; its provider wired no loader, ignored unknown options, accepted schema names PostgreSQL cuts, and its exception messages repeated request values (see CHANGELOG, Fixed and Security) |
| The 4.1.0 draft | Not supported; its `DatabaseConnectionBridge` never reset a connection when the tenant was released and set the row-level security parameter so that it was lost outside a transaction |

## Threat Model

The package decides which tenant a request serves and confines the
database, the cache and the logs to it. The configuration, the tenant
store behind the loader and the identifier mapper, and the hooks are
trusted; the request is not: every header, token, host and path comes
from whoever sent it, and the token's signature is the authentication
layer's to verify. The threats are a request served as another tenant,
one tenant's data reaching another (through a pooled connection, a
cache keyspace or a worker that serves the next request), a silent
fallback to weaker isolation, and request data leaking into logs and
responses.

```
client ─► TenantMiddleware ─► ResolveTenant ─► chain ─► mapper / UUID ─► loader ─► checks ─► TenantRegistry::set()
                                                                                              ├─► ContextStorage (CurrentTenant)
                                                                                              └─► hooks: DatabaseConnectionHook …
handler ─► CacheTenantBridge · LogTenantBridge · OrmTenantBridge (read the registry per call)
after the response ─► RequestSandbox ─► RuntimeSandboxAdapter ─► TenantRegistry::clear() ─► hooks reset the session
```

| Threat | Control in this package | Residual risk | ASVS 5.0 |
|---|---|---|---|
| A request served as another tenant | the loader's context must carry the resolved id (9231); an inactive tenant is refused (9203); a header sent twice is not resolved; a step that fails binds nothing | resolution identifies, it does not authorize: check the principal's membership in the tenant (SPEC-001 §9.3) | V8.4.1 |
| Forged identifiers | the chain order is explicit, the verified token's claim first by default; slugs reach the tenant store only through the application's mapper | a header any client can set is trusted as far as the chain lets it: put it after the token, or behind a gateway that sets it | V8.4.1 |
| A pooled connection carrying a tenant into the next request | `DatabaseConnectionHook` sets the session on activation and resets it on release (`RESET search_path`, the parameter emptied); the worker sandbox releases the tenant after every request; hooks stranded by a cleared storage are released on the next transition | a transaction-mode pooler shares sessions: run the statement of `OrmTenantBridge`, a `SET LOCAL`, inside each transaction instead of the hook; it has no effect outside a transaction; PostgreSQL undoes the reset when a transaction that was open at the release is rolled back later, so a release inside a transaction that began after the tenant was bound resets the session and fails with 9212: recycle the worker; savepoints that the application makes itself are not seen; the hook acts on one session, so not on a connection that splits reads and writes; hooks assume one request at a time per process | V8.4.1 |
| SQL injection through isolation data | schema names quoted as identifiers, embedded quotes doubled; empty names, NUL bytes, names over 63 bytes and `$user` refused before binding; the parameter name checked as a two-part custom parameter; the hook binds the parameter and the id | — | V1.2.4 |
| Two tenants in one schema | names longer than PostgreSQL's 63-byte identifier limit, which the server would cut, and the name `$user`, which it reads as the schema of the account, are refused (9222) | the package does not compare the contexts that your loader builds, nor refuse the names that PostgreSQL keeps for itself: give each tenant a schema name of its own, and none that begins with `pg_` | V8.4.1 |
| One tenant evicting the others' cache | `clear()` with a tenant bound returns false and logs a warning; keys outside PSR-16's types throw before anything is written | a tenant cannot flush its own entries: delete by key | V8.4.1 |
| Silent fallback to weaker isolation | an unknown option or a wrong type fails `fromConfig()`; an option out of range, a missing or wrong hook fails `boot()` | — | V16.5.3 |
| Request data in logs and responses | exception messages and traces carry ids, statuses, option and type names, never request values; control characters neutralised by kariricode/exception; responses are fixed problem documents | the exception logged by the middleware holds the tenant id: treat logs as confidential | V16.2.5, V16.5.1 |
| Shared state between requests | the tenant lives in the ContextStorage; services are readonly; the only mutable state is the hook record, the fallback storage and the provider's container, checked by the conformance suite | `ProcessContextStorage` keeps one context per process: pass the runtime's storage under a runtime that interleaves requests | V15.4 |

## ASVS 5.0

Level 2 is the target. The controls above map to these tests:

| Control | Test |
|---|---|
| A step that fails binds nothing; the loader invariant | `ResolveTenantTest`, `TenantRegistryTest` and `TenantMiddlewareTest` (the `fail-closed` group) |
| Sessions reset on release, with no transaction open; the next request starts without the tenant | `DatabaseConnectionHookTest`, `TenancyServiceProviderTest::aPersistentWorkerNeverCarriesATenantIntoTheNextRequest`, `RuntimeTenantBridgeTest` |
| The isolation statement ends with its transaction | `DatabaseScopeTest::theIsolationStatementEndsWithItsTransaction` |
| Hooks released after an outside clear | `TenantRegistryTest::hooksAreDeactivatedEvenAfterTheStorageWasClearedFromOutside` |
| A header sent twice or a malformed token names no tenant | `HeaderTenantResolverTest`, `JwtClaimTenantResolverTest` |
| Identifiers quoted, names checked | `DatabaseScopeTest`, `TenantContextTest` |
| Cache flush refused in tenant scope | `CacheTenantBridgeTest::clearIsRefusedInTenantScope` |
| No silent fallback | `TenancyConfigurationTest`, `TenancyServiceProviderTest` (the `fail-closed` group) |
| No request values in messages or bodies | `ExceptionsTest`, `TenantIdTest`, the resolver tests, `TenantMiddlewareTest::theBodyNeverCarriesTheExceptionDetails` |
| No shared mutable state | the conformance rules on static and service state |
| No secrets committed | `kcode secret:scan` and its self-test |

## Supply Chain

- Runtime dependencies are `kariricode/contract`, `kariricode/exception`
  and the PSR interfaces (`psr/http-factory`, `psr/http-message`,
  `psr/http-server-handler`, `psr/http-server-middleware`, `psr/log`,
  `psr/simple-cache`). `kariricode/database` and `kariricode/runtime`
  are suggested. No network, file or process access of its own.
- `composer.lock` is committed, resolved from Packagist with a clean
  Composer home, with no path repository; `require-dev` holds the
  packages the suites run against (kariricode/configurator,
  kariricode/database, kariricode/http, kariricode/runtime), no QA tool.
- `composer security` validates the manifest and the lock, audits the
  lock and the toolchain lock (`.kcode/composer.lock`) for advisories,
  scans the tree for secrets (`kcode secret:scan`) and runs the
  `fail-closed` tests (`kcode test --group=fail-closed`).
- `composer sbom` writes a CycloneDX 1.5 document (`kcode sbom`); CI
  keeps it as a build artifact.
- The toolchain is pinned in `devkit.php`; CI installs the kcode release
  that `.github/workflows/ci.yml` names, with a verified SHA-256, pins every action by its full commit SHA and runs
  the dependency review on pull requests.
- Release tags are created by the maintainer (Spec V4.11.0 §32).

## Hardening checklist for applications

- Verify the token before tenancy runs; put the token's claim before a
  header in the chain, or let only a gateway set the header.
- Check that the authenticated principal belongs to the bound tenant.
- Return null from the loader and the mapper for unknown identifiers;
  never interpolate the identifier into a query.
- In a persistent worker, install kariricode/runtime or drive
  `RuntimeTenantBridge` around each request; in jobs, use
  `TenantRegistry::run()`.
- Use `DatabaseConnectionHook` for pooled connections, and end every
  transaction before a tenant is released: in a worker, roll back what a
  request left open before the sandbox releases the tenant, or the release
  fails with 9212 and the worker has to be recycled. With a
  transaction-mode pooler, run `OrmTenantBridge::isolationStatement()` first
  in each transaction instead, and run no query of a tenant outside a
  transaction: there the statement has no effect.
- Write row-level security policies that match no row for an empty
  parameter, as `tenant_id::text = current_setting('app.tenant_id',
  true)` does.
- Inject the cache and log bridges by class; keep the logs, which hold
  tenant ids, confidential.
- Treat 9212, and an exception of a `ContextStorage` of your own, as a reason to
  recycle the worker.
