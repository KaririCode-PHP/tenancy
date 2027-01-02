# SPEC-001: kariricode/tenancy 5.4.0

- **Status:** Stable
- **Version:** 5.4.0
- **Date:** 2027-01-02 (5.3.0: 2026-12-28; 4.2.0: 2026-12-06; 4.0.1: 2026-09-29; 4.0.0: 2026-03-08)
- **Standards:** KaririCode Specification 4.11.0; ARFA 1.3 level 1; OWASP ASVS 5.0 level 2 target
- **Error codes:** TN 9200–9299 (kariricode/exception CODE-BLOCKS.md)

## 1. Purpose

kariricode/tenancy identifies the tenant of each request, binds it in
the kariricode/contract `ContextStorage` through `TenantRegistry`, runs
lifecycle hooks on every switch, and isolates database connections and
queries, PSR-16 caches and PSR-3 logs through pure scopes wired by
stateless bridges. It depends on PSR interfaces (PSR-3, 7, 15, 16, 17),
kariricode/contract and kariricode/exception; kariricode/database and
kariricode/runtime are optional.

## 2. ARFA 1.3

| Principle | Implementation |
|---|---|
| P1 Immutable state | `TenantId`, `TenantContext`, `ResolutionResult`, `CurrentTenant`, `TenantSnapshot` and `TenancyConfiguration` are `final readonly`; resolvers, scopes, bridges, `ResolveTenant` and the middleware are `final readonly`; the request's tenant lives in the ContextStorage (ADR-009) |
| P2 Reactive flow | resolution runs per request; nothing is loaded at boot but the configuration-driven services |
| P3 Adaptive context | `TenantContext::$metadata` carries the application's plan and feature data |
| P4 Protocol agnosticism | resolvers read PSR-7; scopes read nothing; the registry serves HTTP, workers, queues and commands alike |
| P5 Observability | resolution, binding and rejections logged through PSR-3; `ResolutionResult::$trace` explains every miss without request values |

### 2.1 Backed enums (E-003)

| Enum | External contract |
|---|---|
| `TenantStatus` | persisted in the tenant store; the loader maps it back with `TenantStatus::from()` |
| `ResolutionStrategy` | resolver names of the `resolvers` option; the `strategy` field of resolution logs |
| `DatabaseIsolationStrategy` | values of the `strategy` option |
| `TenancyCode` | `getCode()` reads its integer through kariricode/exception's `ErrorCode`; `TenantMiddleware` writes it into response bodies |

## 3. Components

| Area | Types |
|---|---|
| Contracts | `TenantResolver`, `TenantScope`, `TenantLifecycleHook`, `TenantLoader`, `TenantIdentifierMapper` |
| Values | `TenantId` (canonical UUID), `TenantContext`, `ResolutionResult`, `CurrentTenant` (the ContextStorage slot) |
| Enums | `TenantStatus`, `ResolutionStrategy`, `Core\Scope\DatabaseIsolationStrategy` |
| Core\Registry | `TenantRegistry` (`set()`, `clear()`, `run()`, `current()`, `currentOrNull()`, `hasContext()`), `ProcessContextStorage` |
| Resolvers | `HeaderTenantResolver`, `JwtClaimTenantResolver`, `SubdomainTenantResolver`, `PathPrefixTenantResolver`, `ChainTenantResolver` |
| Scopes | `DatabaseScope`, `CacheScope`, `LogScope` |
| Core\Bootstrap | `ResolveTenant` |
| Bridges | `OrmTenantBridge`, `CacheTenantBridge`, `LogTenantBridge`, `DatabaseConnectionHook`, `RuntimeTenantBridge`, `RuntimeSandboxAdapter`, `TenantSnapshot` |
| Core\Middleware | `TenantMiddleware` (PSR-15) |
| Configuration | `TenancyConfiguration` |
| Provider | `TenancyServiceProvider` (kariricode/contract `ServiceProvider`) |
| Exceptions | `TenancyException` (marker), `TenancyCode`, nine concrete exceptions (§4) |

## 4. Error Codes: TN 9200–9299

Every message opens with `[TN_92xx]`; messages name tenant ids,
statuses, options, classes and types, never request values (ADR-008).

| Code | Exception, factory | Family | HTTP (middleware) | Raised when |
|---|---|---|---|---|
| 9200 | `TenantResolutionException::invalidTenantId()` | Protocol | 400 | the raw identifier is not a canonical UUID and no mapper translates it |
| 9201 | `TenantResolutionException::notResolved()` | Protocol | 400 | no resolver identified a tenant; why each declined is in `$trace`, not in the message |
| 9202 | `TenantNotFoundException::forId()`, `::forIdentifier()` | NotFound | 404 | the loader or the mapper knows no such tenant |
| 9203 | `TenantNotActiveException::forTenant()` | PermissionDenied; Validation until 6.0.0 (ADR-012, ADR-013) | 403 | the tenant's status is not active |
| 9210 | `TenantLifecycleException::noTenantBound()` | Runtime | — | `TenantRegistry::current()` with no tenant bound |
| 9211 | `TenantLifecycleException::activationFailed()` | Runtime | 500 | a hook failed on activation; activated hooks were deactivated, nothing is bound |
| 9212 | `TenantLifecycleException::deactivationFailed()` | Runtime | 500 | hooks failed on release; nothing is bound, recycle the worker |
| 9213 | `TenantHeldByTransactionException::onRelease()` | Runtime | 500, inside 9212 | `DatabaseConnectionHook` released a tenant inside a transaction that began after the activation; the session is reset, and a rollback would undo that |
| 9220 | `UnsupportedSubjectException::forScope()` | Validation | — | a scope got a subject of the wrong type |
| 9221 | `InvalidCacheKeyException::illegalKey()` | Validation (PSR-16) | — | a `setMultiple()` key is neither a string nor an integer |
| 9222 | `InvalidTenantContextException::schemaNameEmpty()`, `::schemaNameWithNulByte()`, `::schemaNameTooLong()`, `::schemaNameOfTheAccount()` | Validation | 500 | the schema name is empty, has a NUL byte, is longer than 63 bytes, or is `$user`; the loader builds the context inside the request |
| 9223 | `InvalidTenantContextException::invalidCachePrefix()` | Validation | 500 | the cache prefix is outside A-Z, a-z, 0-9, `_`, `.`, `-` |
| 9231 | `TenantLoaderException::contextMismatch()` | Runtime | 500 | the loader returned another tenant's context |
| 9240 | `ConfigurationException::optionUnknown()`, `::strategyUnknown()`, `::resolversNotAList()`, `::optionNotAString()`, `::optionNotAnInteger()`, `::hooksNotAListOfIds()`, `::headerNameEmpty()`, `::jwtClaimEmpty()`, `::subdomainBasePartsBelowOne()`, `::pathSegmentBelowOne()`, `::pathSegmentBelowTwo()`, `::pathPrefixEmpty()`, `::resolverChainEmpty()`, `::rlsParameterMalformed()`, `::cacheSeparatorInvalid()` | Configuration | — | an option unknown, of the wrong type or out of range; the option is in `$option` |
| 9241 | `ConfigurationException::bindingMissing()`, `::bindingOfAnotherType()` | Configuration | — | a container entry missing or of the wrong type; `$serviceId`, `$expectedType`, `$givenType` |
| 9242 | `ConfigurationException::bootBeforeRegister()` | Configuration | — | `boot()` before `register()` |

"—" means the code does not occur on the middleware's path, or occurs
before any request. 9230 is not used (ADR-004). Each named constructor
states one rule; `invalidOption()`, `invalidBinding()` and
`invalidSchemaName()`, which took a text, are deprecated until 6.0.0, and
every exception's public constructor is deprecated, private in 6.0.0
(ADR-013).

### 4.1 Public error body

`TenantMiddleware` answers a rejection with an RFC 9457 problem
document, `Content-Type: application/problem+json`:

```json
{"type": "about:blank", "title": "Bad Request", "status": 400,
 "detail": "The tenant could not be identified from the request.", "code": "TN_9201"}
```

| Status | Title | Detail |
|---|---|---|
| 400 | Bad Request | The tenant could not be identified from the request. |
| 403 | Forbidden | The tenant is not active. |
| 404 | Not Found | The tenant was not found. |
| 500 | Internal Server Error | The request could not be processed. |

The exception goes to the PSR-3 log only, at warning level for 4xx and
error level for 500.

## 5. Request Life Cycle

```
HTTP request
  │
TenantMiddleware::process()
  │
ResolveTenant::bootstrap()
  ├─ ChainTenantResolver::resolve()       first found result wins (ADR-002)          9201
  ├─ raw identifier → TenantId            mapper, or canonical UUID (ADR-004)        9202, 9200
  ├─ TenantLoader::find(id)               null → not found                           9202
  ├─ context id == resolved id?           otherwise nothing is bound                 9231
  ├─ context active?                                                                 9203
  └─ TenantRegistry::set(context)         ContextStorage slot CurrentTenant (ADR-009)
       ├─ previous tenant released        hooks deactivated in reverse               9212
       └─ hooks activated in order        failure → rollback, nothing bound          9211
  │
RequestHandler::handle()                  bridges read the registry on every call
  ▼
Response, then the worker's sandbox releases the tenant (ADR-001)
```

Queue jobs and console commands pass no request: they call
`TenantRegistry::run($context, $work)`, or `set()` and `clear()`, and
trigger the same transitions. Each `onTenantActivated()` that returns is
matched by exactly one `onTenantDeactivated()`, which receives the
released context.

## 6. Worker Mode

```
Boot (kariricode/runtime installed, RequestSandbox bound):
  TenancyServiceProvider::boot()
    → RequestSandbox::register('tenancy.tenant', RuntimeSandboxAdapter)

Each request:
  RequestSandbox::before() → adapter.snapshot() → TenantSnapshot(none)
  … request …
  RequestSandbox::after()  → adapter.restore()  → TenantRegistry::clear()
                                                → hooks deactivated in reverse
```

A failure of the hooks on release raises 9212 after every hook has run
and nothing is bound; the runtime's sandbox reports it (RT_9430) and
ends the worker instead of serving the next request with stale
resources. The bridges keep no tenant, so releasing the registry
releases them all. Other worker loops drive `RuntimeTenantBridge`
directly. Hooks act on process-wide resources and assume one request at
a time per process; bindings follow the ContextStorage, so with a
storage per coroutine or fiber the bridges read each request's own
tenant (ADR-005, ADR-009).

## 7. Configuration

`TenancyConfiguration::fromConfig($config['tenancy'] ?? [])` reads the
section; an unknown option or a value of the wrong type throws 9240
there, ranges and formats when `TenancyServiceProvider::boot()` builds
the services (ADR-007).

| Option | Type | Default | Notes |
|---|---|---|---|
| `strategy` | string | `schema_search_path` | `schema_search_path`, `rls_parameter`, `query_condition` |
| `rls_parameter` | string | `app.tenant_id` | a custom PostgreSQL parameter: two identifiers joined by a dot |
| `resolvers` | list | `['jwt_claim', 'header']` | the chain, in order; also `subdomain`, `path_prefix`; at least one |
| `header` | string | `X-Tenant-ID` | not empty |
| `jwt_claim` | string | `tenant_id` | not empty |
| `subdomain_base_parts` | int | `2` | 1 or more; `3` for `*.example.com.br` |
| `path_segment` | int | `2` | 1 or more; 2 or more with a prefix (`/tenants/{id}` → 2) |
| `path_prefix` | string or null | `tenants` | null disables the check |
| `hooks` | list of container ids | `[]` | `TenantLifecycleHook` services, activated in order |

The application binds `TenantLoader` and, for slugs,
`TenantIdentifierMapper`. `TenantContext::forTenant(id, name, status,
schema)` derives the schema (the id) and the `t_{id}` cache prefix; use
`withMetadata()` for plan data and the constructor for another prefix.

## 8. Ecosystem

| Package | Integration | Dependency |
|---|---|---|
| kariricode/contract ^2.14.1 | `ContextStorage`, `ServiceProvider`, `BindableContainer`, exception families | require |
| kariricode/exception ^3.0 | exception bases, `ErrorCode`, the code registry | require |
| kariricode/database ^5.0 | `DatabaseConnectionHook` acts on its `Connection` | suggest |
| kariricode/runtime ^6.3 | `RuntimeSandboxAdapter` implements its `Sandboxable` | suggest |
| kariricode/orm, or another query layer | the application runs `OrmTenantBridge::isolationStatement()` and adds `tenantIdForQuery()`; no KaririCode package calls them | none |
| kariricode/cache, kariricode/logging | PSR-16 and PSR-3 backends the bridges decorate | none |

Only `DatabaseConnectionHook`, `RuntimeSandboxAdapter` and the provider
name an optional package; the conformance suite checks it.

## 9. Security

### 9.1 SQL identifiers and parameters

`DatabaseScope` quotes the schema name as an identifier, embedded quotes
doubled; `TenantContext` refuses an empty name, a NUL
byte, names over 63 bytes, which PostgreSQL would cut, giving two
tenants whose names share 63 bytes one schema (checked on PostgreSQL
16), and `$user`, which a search_path reads as the schema named after
the account, quoted or not (ADR-015). `SET LOCAL` inlines a validated UUID; the parameter name is
configuration, checked as a two-part custom parameter.
`DatabaseConnectionHook` binds the parameter and the id to
`set_config()`.

`isolationSql()` and `OrmTenantBridge::isolationStatement()` give a
`SET LOCAL` for both PostgreSQL strategies: it ends with its transaction and
has no effect outside one. `searchPathSql()` gives the session-level `SET`
that `DatabaseConnectionHook` resets on release (ADR-014).

### 9.2 Resolver trust boundary

`JwtClaimTenantResolver` decodes the payload without verifying the
signature; the authentication layer verifies the token first. Resolvers
never throw. A header sent more than once is not resolved.

### 9.3 Identification is not authorization

Resolution answers "which tenant does this request address?", not "may
this principal act in it?". The application checks that the
authenticated principal belongs to the resolved tenant; otherwise a user
of tenant A addresses tenant B through any client-controlled
identifier.

### 9.4 Error disclosure

Exception messages hold resolver traces, tenant ids, statuses and
option names, never request values; `TenantMiddleware` returns only the
fixed body of §4.1 and logs the exception (OWASP ASVS 5.0 V16.5.1,
CWE-209).

### 9.5 Cross-tenant leakage

The tenant lives in the ContextStorage; the sandbox releases it after
every request, with the hooks; `DatabaseConnectionHook` resets the
session; the loader invariant (9231) stops a loader bug from binding
another tenant.

### 9.6 Fail closed

| Situation | Behaviour |
|---|---|
| a hook fails on activation | activated hooks rolled back, nothing bound, 9211 |
| hooks fail on release | every hook still runs, nothing bound, 9212 (recycle the worker) |
| `clear()` of the cache in tenant scope | refused (`false` and a warning) (ADR-006) |
| a snapshot the adapter did not capture | the tenant is released, never bound from unknown data |
| the ContextStorage cleared from outside | hooks still deactivated on the next `set()` or `clear()` |
| the loader returns another tenant | nothing bound, 9231 |
| an unknown option, a wrong value, a missing hook | the boot fails, 9240 or 9241 (ADR-007) |
| a tenant header sent twice, a malformed token | not resolved; the next resolver runs, or 9201 |
| a parameter name that is not a custom parameter | refused, 9240; a schema name is always quoted (§9.1) |
| a schema name or a cache prefix that cannot isolate | refused before anything is bound, 9222 or 9223 |
| the ContextStorage fails while the next tenant is bound | no tenant stays bound, unless the storage refuses the release as well; the exception of the storage reaches the caller |
| the ContextStorage fails while a tenant is released | the exception of the storage reaches the caller; the next `set()` or `clear()` deactivates the hooks |
| a tenant released, landlord code queries | the database session reset; no schema, no parameter |
| a tenant released inside a transaction that began after it was bound | the session reset, nothing bound, 9212 with 9213 as its cause (L-6) |
| a transaction that ran the isolation statement ends | the statement ends with it; the connection keeps no tenant (ADR-014) |

These cases form the `fail-closed` test group.

### 9.7 OWASP ASVS 5.0, level 2

`extra.kariricode.asvs` declares level 2 as the target of the
requirements this component implements; it certifies no application.

| Requirement | Contribution |
|---|---|
| V8.4.1 cross-tenant controls | database, cache and log scopes; the tenant released per request; the loader invariant; the cache flush refused |
| V16.5.3 fail securely | §9.6 |
| V16.5.1 generic error messages | the fixed problem documents of §4.1 |
| V16.3 security events logged | rejected requests and refused flushes logged through PSR-3 |
| V16.2.5 no sensitive data in logs | messages and traces without request values |

The application owns authentication, membership (§9.3) and the token's
signature (§9.2).

## 10. Quality Gates

The gates of Specification 4.11.0 §29.1 run through KaririCode DevKit
(ADR-011); the results are recorded in
[QD-V4110-COMPLIANCE](../quality/QD-V4110-COMPLIANCE.md).

## 11. Known Limitations

| Id | Topic | Status |
|---|---|---|
| L-1 | `SubdomainTenantResolver` returns labels such as `www`; the mapper decides | by design |
| L-2 | the default cache prefix and separator take 39 of the 64 characters PSR-16 guarantees for a key, and the prefix has the id's hyphens, outside the guaranteed alphabet; PSR-16 implementations may accept them, kariricode/cache does | documented |
| L-3 | lifecycle hooks act on process-wide resources: not for runtimes that interleave requests in one process; bindings and bridges follow the ContextStorage | documented |
| L-4 | `RuntimeSandboxAdapter` was checked against stand-ins of the runtime's 4.0.5 contract | closed: kariricode/runtime is a development dependency, and the suites run against its published releases (ADR-001) |
| L-5 | the search_path set by `DatabaseConnectionHook` holds only the tenant's schema; kariricode/database's `TenancyMiddleware` adds `public` when a session opens | documented |
| L-6 | `DatabaseConnectionHook` compares the transaction and the nesting level of the release with those of the activation (ADR-010). It does not see a savepoint made with `createSavepoint()` or in SQL, nor a second savepoint of the same level after the one of the activation ended. A tenant bound in a transaction that is rolled back while it is bound is off the session | documented |
| L-7 | `DatabaseConnectionHook` acts on one session: on a connection that splits reads and writes, activation and release can reach different sessions | documented |
| L-8 | custom cache prefixes can overlap: one that begins with another one followed by the separator shares keys with it; the default prefixes cannot | documented |
| L-9 | a tenant left bound by an earlier request stays bound until the next one is bound, also when the resolution fails: release it after each request (ADR-001) | documented |
| L-10 | `TenantContext` does not refuse schema names that begin with `pg_`, which PostgreSQL keeps for itself; `pg_temp` does not separate tenants that share a connection (ADR-015) | documented |
| L-11 | when the ContextStorage fails while a tenant is released, that tenant can stay bound until the next `set()` or `clear()`, which deactivates the hooks | documented |

## 12. Files

| Path | Files |
|---|---:|
| src/Core/Bootstrap/ | 1 |
| src/Integration/ | 7 |
| src/Configuration/ | 1 |
| src/Contract/ | 5 |
| src/Enum/ | 2 |
| src/Exception/ | 12 |
| src/Core/Middleware/ | 1 |
| src/Provider/ | 1 |
| src/Core/Registry/ | 2 |
| src/Core/Resolver/ | 5 |
| src/Core/Scope/ | 4 |
| src/ValueObject/ | 4 |
| **src/** | **45** |
| docs/adr/ | 15 |
| docs/spec/ | 1 |

## 13. Errata

### 13.1 4.0.1 against its tarball (2026-12-06)

Each was reproduced on the tarball's code before it was fixed; each fix
has a regression test.

| Id | Severity | Area | Defect | Test |
|---|---|---|---|---|
| N-01 | High | Provider | the provider never wired a loader: every request through the container's middleware failed with 9230 (500) unless code changed the shared `ResolveTenant` | `TenancyServiceProviderTest::aRequestIsServedThroughTheContainersMiddleware` |
| N-02 | High | Configuration | an unknown option was ignored: a misspelled `stategy` left `schema_search_path` in place | `TenancyConfigurationTest::anUnknownOptionIsRefused` |
| N-03 | High | Scope | a schema name over 63 bytes was accepted; PostgreSQL cuts it, so two tenants could share a schema | `TenantContextTest::aSchemaNameThatCannotIsolateIsRefused` |
| N-04 | Medium | Errors | 9200 repeated the raw header value (a credential sent by mistake reached the logs); 9201 traces repeated hosts and paths | `TenantIdTest::anythingElseIsRefusedWithoutRepeatingTheValue`, `PathPrefixTenantResolverTest::tracesNeverRepeatThePath` |
| N-05 | Medium | Resolver | a header sent twice resolved to its first value | `HeaderTenantResolverTest::aHeaderSentTwiceIsAmbiguousAndNotResolved` |
| N-06 | Medium | State | the registry, the chain and `ResolveTenant` were shared mutable services (Spec V4.3.3 §12) | `ArfaConformanceTest::servicesKeepNoMutableStateOutsideTheDocumentedExceptions` |
| N-07 | Low | Resolver | the bearer scheme was matched case-sensitively; `bearer` was not resolved | `JwtClaimTenantResolverTest::theSchemeIsMatchedWithoutRegardToCase` |
| N-08 | Low | Resolver | `example.com.` (a fully qualified host) resolved the label `example`; `SubdomainTenantResolver(0)` resolved the apex label | `SubdomainTenantResolverTest::aHostWithoutASubdomainIsNotResolved`, `::aBaseOfNoLabelsIsRefused` |
| N-09 | Low | Scope | the parameter name check accepted a trailing newline and one-part names, which PostgreSQL rejects unless they are built-in parameters | `DatabaseScopeTest::aParameterThatIsNotACustomOptionIsRefused` |

### 13.2 The 4.1.0 draft's DatabaseConnectionBridge (2026-12-06)

| Id | Severity | Defect | Test |
|---|---|---|---|
| D-01 | Critical | nothing reset the connection when the tenant was released: a pooled connection kept tenant A's search_path into the next request | `TenancyServiceProviderTest::aPersistentWorkerNeverCarriesATenantIntoTheNextRequest` |
| D-02 | High | `set_config(…, true)` outside a transaction is gone before the next statement (PostgreSQL 16): row-level security saw no tenant | `DatabaseConnectionHookTest::rowLevelSecuritySetsTheParameterForTheSessionAndEmptiesIt` |
| D-03 | High | the bridge kept a pushed copy of the tenant: `reapplyIsolation()` after the registry was cleared applied the previous tenant again | `DatabaseConnectionHookTest::throughTheRegistryEveryTenantIsReleasedBeforeTheNextIsSet`, `ArfaConformanceTest::servicesKeepNoMutableStateOutsideTheDocumentedExceptions` |

### 13.3 4.0.0 against 4.0.1 (2026-09-29)

The 4.0.1 hardening fixed T-01 (a duck-typed sandbox service crashed the
worker at boot), T-02 (bridges kept the previous tenant), T-03 and T-20
(`getMultiple()` keys and missing keys), T-04 (`:` separator), T-05
(slugs always refused), T-06 (a loader's mismatched context bound),
T-07 (PSR packages missing from `require`), T-08, T-09, T-11, T-18 and
T-21 (configuration ignored, dropped or checked late), T-10 (error
bodies with internal details), T-12 (the parameter name unvalidated),
T-13 (IP hosts resolved), T-14 (`metaValue()` and stored nulls), T-15
(PHPStan max), T-16 (`TenantAware` push-only), T-17 (a tenant could
flush every tenant's cache), T-19 (illegal keys cast) and T-22 (a public
constructor on the exception). Their tests are kept.

### 13.4 5.2.2 against 5.3.0

| Id | Severity | Defect | Test |
|---|---|---|---|
| S-01 | Critical | for `SchemaSearchPath`, `isolationSql()` and `OrmTenantBridge::isolationStatement()` gave a session-level `SET search_path`: the connection kept the tenant's schema after the transaction | `DatabaseScopeTest::theIsolationStatementEndsWithItsTransaction` |
| S-02 | Medium | the schema name `$user` was accepted: a tenant with this name had no schema of its own (ADR-015) | `TenantContextTest::aSchemaNameThatCannotIsolateIsRefused` |
| S-03 | Low | `SubdomainTenantResolver` gave `10` for the host `10.0.0.7.`, and an empty identifier for a host whose first label is empty (ADR-002) | `SubdomainTenantResolverTest::aHostWithoutASubdomainIsNotResolved` |

## 14. References

- PSR-3, PSR-7, PSR-15, PSR-16, PSR-17: https://www.php-fig.org/psr/
- RFC 9457 (problem details); RFC 9110 §5.3, §11.1; RFC 7519 §7.2;
  RFC 6750 §2.1; RFC 9562 §4
- PostgreSQL 16: identifiers (§4.1.1), customized options (§20.16),
  row security policies (§5.8), `set_config()`, `SET`, `RESET`
- OWASP ASVS 5.0: V8.4.1, V16.2.5, V16.3, V16.5; CWE-209, CWE-532
- spatie/laravel-multitenancy; stancl/tenancy
- KaririCode Spec V4.3.3; ARFA 1.3; kariricode/contract ADR-005;
  kariricode/runtime ADR-002 and ADR-006; kariricode/exception
  CODE-BLOCKS.md
