# Changelog

All notable changes to `kariricode/tenancy` are documented here. The
format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/)
and the project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Tests

- The development requirement on `kariricode/http` accepts 7.0 beside 6.x. The
  middleware uses only PSR-7, PSR-15 and PSR-17, so nothing that 7.0 changes reaches it.

## [5.4.0] - 2027-01-02

### Security

- `DatabaseConnectionHook` refuses a release that a rollback can undo. When a
  transaction was open that began after the tenant was bound, its rollback gave
  the session the tenant again, while the registry had none or the next one. Now
  the session is reset, nothing is bound, and `TenantLifecycleException` 9212 has
  the new `TenantHeldByTransactionException` (9213) as its cause: recycle the
  worker. **What to change:** end every transaction before a tenant is released,
  and do not bind another tenant, with `set()` or `run()`, inside a transaction
  that began while one was bound. `run()` inside a transaction that was open with
  no tenant bound works as before.

### Fixed

- When the `ContextStorage` fails on a release, the next `set()` or `clear()`
  deactivates the hooks. The registry forgot their tenant before it wrote the
  storage, so they kept it.
- The PSR-16 cache and the PSR-3 logger are called by position. One whose
  parameters have names of its own, which PHP allows, got an `Error`.

## [5.3.1] - 2027-01-02

### Fixed

- `TenantRegistry::run()` binds the outer tenant again when a hook refuses the
  inner one and the hooks before it were deactivated without a failure. Before,
  the worker stayed without a tenant, so what ran after a caught exception read
  nothing. When a release or a rollback fails, nothing is bound, as before (9211
  or 9212): recycle the worker.

## [5.3.0] - 2026-12-29

`composer update kariricode/tenancy` alone can leave 5.2.2 in place and report
no error. This version needs `kariricode/exception` 3.0, and a requirement of
2.x holds it back, in your own `composer.json` or in another package, such as
`kariricode/runtime` and `kariricode/http` before 6.3.0. Update them together:
`composer update "kariricode/*"`.

An application on `kariricode/framework` needs version 6.6.0 of it or later: up to
6.5.0 it needs 2.x too. An application that stays at 5.2.2 for now, and runs the
isolation statement of `SchemaSearchPath` in its transactions, has to write
`SET LOCAL` in place of the `SET` of that statement (see *Security*).

### Security

- `DatabaseScope::isolationSql()`, its `apply()` and
  `OrmTenantBridge::isolationStatement()` give `SET LOCAL search_path` for
  `SchemaSearchPath`, the default strategy. From 4.2.0 to 5.2.2 they gave a
  session-level `SET search_path`, so a connection kept the tenant's schema
  after the transaction, where another request could use it (ADR-014).
  `DatabaseConnectionHook` and `searchPathSql()` are unchanged. This is an
  exception to the [compatibility promise](README.md#compatibility), for security.
  **What to change:** `SET LOCAL` has no effect outside a transaction. An
  application that runs this statement outside a transaction must run it first
  inside each transaction, or use `DatabaseConnectionHook`. When you deploy
  this version, close the connections that the previous version used,
  including those a pooler holds: they may still have a tenant's schema.
- `TenantContext` refuses the schema name `$user` (9222). In a `search_path`
  PostgreSQL reads it as the schema of the account, quoted or not, so a tenant
  with this name had no schema of its own. This is an exception to the
  [compatibility promise](README.md#compatibility), for security
  ([ADR-015](docs/adr/ADR-015-the-schema-name-of-the-account-is-refused.md)).
  **What to change:** before you update, look for this name in your store of
  tenants. A tenant that uses the schema of the account on purpose needs the
  name of that schema. With `$user`, each of its requests is answered with 500
  from this version on. The refusal has a named constructor of its own,
  `InvalidTenantContextException::schemaNameOfTheAccount()`.

### Fixed

- `SubdomainTenantResolver` gives no tenant for an IP address with a trailing
  dot (`https://10.0.0.7./` gave `10`) or for a host whose first label is
  empty (it gave an empty identifier). The next resolver of the chain runs, or
  the request is refused with 9201. This is an exception to the
  [compatibility promise](README.md#compatibility), to correct a wrong result
  ([ADR-002](docs/adr/ADR-002-tenant-resolution-as-a-chain.md)).

### Changed

- **`kariricode/exception` ^3.0 is required.** 2.x is no longer accepted, because its support ends.
  Exception 3.0 changes no class, family, code or message of the exceptions of this package. Only code that
  uses `InvalidCodeBlockException`, `InvalidErrorCodeTableException` or `InvalidFailureException` of
  `kariricode/exception` may have to change: 3.0 replaces the last two by six classes, and every one is
  built by a named constructor. See its
  [upgrade guide](https://github.com/KaririCode-PHP/exception/blob/main/UPGRADE.md#upgrading-from-2x-to-30).
- `kariricode/runtime` stays optional. With it, this version needs 6.3 or later:
  the earlier versions need Exception 2.x.
- Resolving and binding a tenant runs fewer instructions than in 5.2.2;
  [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md) has the counts.
  Without a logger, a request whose tenant is found builds no log entry. Without
  hooks, `set()` writes the next tenant over the last one: a `ContextStorage` of
  your own no longer gets an empty `CurrentTenant` before it.
- The suites and the analysers read kariricode/runtime from its published
  releases (`^6.3` in `require-dev`) instead of copies of three of its types
  (Specification 4.9.0, E-096; ADR-001). No runtime change.
- The build checks cognitive complexity with KaririCode Devkit (Specification
  4.10.1, E-099) instead of an abandoned external rule. No runtime change.
- The `fail-closed` test group also covers repeated headers, malformed tokens,
  schema names and parameter names, and `composer security` runs it.
- The package declares KaririCode Specification 4.11.0 (`extra.kariricode.spec`), and its quality
  record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md). CI runs the gates with
  KaririCode DevKit 1.15.0, pinned by version and SHA-256.

### Documentation

- The README, `SECURITY.md`, SPEC-001 and the docblocks name limits that are not
  new: end every transaction before a tenant is bound or released, because a
  later rollback undoes the statement of `DatabaseConnectionHook`; do not use the hook on
  a connection that splits reads and writes; give no tenant a schema name that
  begins with `pg_`; recycle the worker when a `ContextStorage` of your own
  fails; custom cache prefixes can overlap; a PSR-16 cache or PSR-3 logger must
  keep the parameter names of its interface.
- `ResolutionStrategy::defaultChain()` says that it is not the default of the
  `resolvers` option; it still returns the four strategies.
- The README opens with what the library is for, its use cases and its
  feature families (Specification 4.11.0 §17.2, E-101).

## [5.2.2] - 2026-12-21

### Added

- Pilot of the kariricode/configurator entry (`tests/Integration/ConfiguratorPilotTest.php`): with no `tenancy` section `TenancyConfiguration::fromConfig()` gives the constructor defaults, overrides keep the other defaults, invalid values are refused, and `register()` plus `boot()` resolve no database `Connection` until `DatabaseConnectionHook` is built. No runtime change and no `ConfigProvider`; `kariricode/configurator` joins `require-dev`, and the README documents the entry.

### Changed

- Tests build PSR-7 messages with `kariricode/http` instead of `nyholm/psr7`, so every
  development dependency is a KaririCode package.

## [5.2.1] - 2026-12-20

### Changed

- SECURITY.md: private vulnerability reports go to security@kariricode.org,
  and a "Policy boundaries" section states what the policy covers.
  Documentation only; no runtime changes.

## [5.2.0] - 2026-12-18

### Added

- `TenancyServiceProvider` is declared under `extra.kariricode.providers` of composer.json,
  so kariricode/framework 6.1 boots it when the package is installed
  (framework ADR-021); an application that builds it with its own
  configuration passes that instance, which takes the place of the
  declared class.

## [5.1.0] - 2026-12-17

Conformance with KaririCode Specification 4.8.1 (ADR-013). Nothing a 5.0
caller uses is removed; codes, families and message wording stay, except
the message of `notResolved()`, which no longer repeats the trace.

### Added

- One named constructor per rule (§8.4, E-073): in `ConfigurationException`,
  `optionUnknown()`, `strategyUnknown()`, `resolversNotAList()`,
  `optionNotAString()`, `optionNotAnInteger()`, `hooksNotAListOfIds()`,
  `headerNameEmpty()`, `jwtClaimEmpty()`, `subdomainBasePartsBelowOne()`,
  `pathSegmentBelowOne()`, `pathSegmentBelowTwo()`, `pathPrefixEmpty()`,
  `resolverChainEmpty()`, `rlsParameterMalformed()`,
  `cacheSeparatorInvalid()`, `bindingMissing()` and `bindingOfAnotherType()`;
  in `InvalidTenantContextException`, `schemaNameEmpty()`,
  `schemaNameWithNulByte()` and `schemaNameTooLong()`.
- Typed failure data, `public private(set)`: `$tenantId`, `$status`,
  `$strategy`, `$trace`, `$resolvedId`, `$loadedId`, `$scope`,
  `$givenType`, `$option`, `$serviceId`, `$expectedType`.
- The lane `tenancy-resolve` and `composer perf-cachegrind` (§13.4, E-078,
  E-094): 1,000 requests per pass through `TenantMiddleware`, every answer
  read; 23,684,092 instructions with OPcache and 15,855,561 with JIT per
  pass on PHP 8.4.28, as in 5.0.0.
- `ExceptionShapeTest` and `TestNamesTest` in the conformance suite.

### Changed

- Every call site throws the constructor of its rule where it finds the
  fault; `TenancyConfiguration` no longer builds an exception before it
  knows it will throw it, and `TenantContext` checks the schema name in its
  constructor (E-074).
- `TenantResolutionException::notResolved()` states the rule in its
  message and keeps the resolution trace in `$trace`.
- The two inline overrides name the analyser limitation beside them
  (E-077); `CacheTenantBridge::setMultiple` keeps the name PSR-16 imposes
  (E-089).
- The test with a `test` prefix takes the name of the behaviour it checks
  (§19.8, E-091).
- The Validation base of `TenantNotActiveException` stays until 6.0.0:
  5.0.0 moved namespaces only, and dropping it in a minor release would
  break `catch (Validation)` (ADR-012, ADR-013).
- CI runs KaririCode Devkit 1.9.0 from its release PHAR, checked by
  SHA-256; `composer.json` declares Specification 4.8.1.

### Deprecated

- `ConfigurationException::invalidOption()` and `invalidBinding()`,
  `InvalidTenantContextException::invalidSchemaName()`, which take a text:
  removed in 6.0.0.
- The public constructor of every exception, which each inherited from its
  `kariricode/exception` base: private in 6.0.0.

## [5.0.0] - 2026-12-17

The folders of `src/` follow the project structure of the KaririCode
Specification (§31). No behaviour changes: the moved classes keep their
names and their code, and only their namespaces change.

### Changed

- **Breaking:** only the roles of §31 stay at the top of `src/`
  (`Contract`, `ValueObject`, `Core`, `Configuration`, `Exception`,
  `Event`, `Integration`, `Provider`, plus `Enum` and `Attribute`); the
  folders of the domain move under `Core/` and `Bridge` becomes
  `Integration`. Update the imports:

  | 4.x | 5.0 |
  |---|---|
  | `KaririCode\Tenancy\Bootstrap\` | `KaririCode\Tenancy\Core\Bootstrap\` |
  | `KaririCode\Tenancy\Bridge\` | `KaririCode\Tenancy\Integration\` |
  | `KaririCode\Tenancy\Middleware\` | `KaririCode\Tenancy\Core\Middleware\` |
  | `KaririCode\Tenancy\Registry\` | `KaririCode\Tenancy\Core\Registry\` |
  | `KaririCode\Tenancy\Resolver\` | `KaririCode\Tenancy\Core\Resolver\` |
  | `KaririCode\Tenancy\Scope\` | `KaririCode\Tenancy\Core\Scope\` |

- The tests mirror the new folders.
- The tests run against kariricode/database ^5.0, which moved its
  folders the same way.
- `RuntimeSandboxAdapter` and the provider follow kariricode/runtime 5.0,
  which moved its sandbox to `KaririCode\Runtime\Core\Sandbox\`; the
  suggestions name kariricode/runtime ^5.0 and kariricode/database ^5.0.
- The lock moves to kariricode/contract 2.16.1, kariricode/database
  5.0.0 and kariricode/exception 2.1.12.

### Added

- `tests/Conformance/ProjectStructureTest.php` keeps the folders of
  `src/` and `tests/` to §31, and `NamedArgumentsTest.php` keeps the calls
  to §30, on every run.

## [4.3.0] - 2026-12-12

### Fixed

- `TenantNotActiveException` (9203) implements `PermissionDenied`, so an edge
  that encodes failures by category (KaririCode Specification ADR-001)
  answers a suspended, provisioning or terminated tenant with 403 or
  PERMISSION_DENIED, as `TenantMiddleware` does, instead of 422 or
  INVALID_ARGUMENT (ADR-012). It keeps the Validation family until 5.0.0, so
  `catch (Validation)` keeps catching it.

### Changed

- Requires kariricode/contract `^2.14.1` and kariricode/exception `^2.1`.

### Deprecated

- The Validation family of `TenantNotActiveException`; 5.0.0 builds it on
  `PermissionDeniedException`.

## [4.2.0] - 2026-12-06

The first tagged release. Nothing was tagged or published on Packagist
before and the repository had no commits; the earlier code exists in two
component tarballs: 4.0.1 (2026-09-29), the hardened line this release
is built on, and the 4.1.0 draft (March 2026, versioned in October),
which added `DatabaseConnectionBridge` to the unhardened 4.0.0 design.
4.2.0 takes the 4.0.1 design, ports that bridge as a lifecycle hook and
brings both to Spec V4.3.3, so its number follows both. The notes below
compare with the tarballs, for anyone who used them; every fix was
reproduced on the tarball's code first.

### Spec V4.3.3 conformance (2026-12-06)

**Breaking** (against the 4.0.1 tarball)

- Requires `kariricode/contract` ^2.12 and `kariricode/exception`
  ^2.0.3, and no longer `psr/container`; `kariricode/database` ^4.4 and
  `kariricode/runtime` ^4.0.5 are suggested.
- Exceptions are built on kariricode/exception, each in one
  kariricode/contract family, with codes `[TN_9200]` to `[TN_9242]`:
  `TenancyException` is the marker interface, and the concrete
  exceptions are `TenantResolutionException` (9200, 9201, Protocol),
  `TenantNotFoundException` (9202), `TenantNotActiveException` (9203,
  Validation), `TenantLifecycleException` (9210–9212, with `$failures`),
  `UnsupportedSubjectException` (9220), `InvalidCacheKeyException`
  (9221), `InvalidTenantContextException` (9222, 9223, new),
  `TenantLoaderException` (9231) and `ConfigurationException`
  (9240–9242). 9230 is no longer used. No SPL exception is thrown
  (ADR-008).
- The request's tenant lives in the kariricode/contract
  `ContextStorage` (slot `CurrentTenant`): `new TenantRegistry($storage,
  hooks: [...])`, with a `ProcessContextStorage` when none is given.
  Hooks are constructor arguments; `addLifecycleHook()` is gone. New
  `TenantRegistry::run()` binds a tenant for one unit of work and
  restores the previous binding (ADR-009, ADR-005).
- The loader and the identifier mapper are contracts,
  `TenantLoader::find(TenantId): ?TenantContext` and
  `TenantIdentifierMapper::find(string, ResolutionStrategy): ?TenantId`,
  given to `ResolveTenant`'s constructor; `withLoader()` and
  `withIdentifierMapper()` are gone. `bootstrap()` takes a request (no
  null) and returns the bound context (ADR-004).
- `ChainTenantResolver` takes its resolvers in the constructor and
  refuses an empty list; `add()`, `fromResolvers()` and `count()` are
  gone. `ResolutionResult::tenantId()` is gone (ADR-002).
- `TenancyServiceProvider` implements kariricode/contract's
  `ServiceProvider` and takes a `TenancyConfiguration`, read with
  `TenancyConfiguration::fromConfig()`; it no longer reads the
  configurator or the container's `config` entry, and the `jwt` alias is
  not accepted (ADR-007).
- `DatabaseScope` exposes `$strategy` and `$rlsParameter`;
  `isolationSql()` returns null for `QueryCondition` instead of
  throwing; new `searchPathSql()`. The parameter must be a two-part
  custom parameter.
- `TenantMiddleware` answers with an RFC 9457 problem document
  (`application/problem+json`, `code` such as `TN_9201`) instead of
  `{"error", "code", "message"}`.
- Resolver, scope and context constructors check their arguments: empty
  header or claim names, a base domain of no labels, a path index out of
  range, a cache separator outside the PSR-16 safe characters (9240),
  schema names and cache prefixes that cannot isolate (9222, 9223).

**Breaking** (against the 4.1.0 draft)

- `TenantAware` and `DatabaseConnectionBridge` are replaced by
  `TenantLifecycleHook` and `DatabaseConnectionHook`, typed against
  kariricode/database's `Connection`, which sets the session for the
  tenant and resets it on release (ADR-010).
  `DatabaseScope::isolationSqlWithBindings()` is gone.

**Fixed**

- The provider never wired a loader: every request through the
  container's `TenantMiddleware` failed with 9230 (500) unless code
  changed the shared `ResolveTenant` (4.0.1).
- An unknown configuration option was ignored, so a misspelled
  `stategy` left `schema_search_path` in place (4.0.1).
- A schema name over 63 bytes was accepted; PostgreSQL cuts it, and two
  tenants whose names share 63 bytes would share a schema (4.0.1;
  checked on PostgreSQL 16).
- A tenant header sent twice resolved to its first value, which a proxy
  appending its own value could not override (4.0.1).
- The bearer scheme was matched case-sensitively, so `bearer` tokens
  were not resolved; a JSON list payload was read as claims (4.0.1).
- `example.com.`, a fully qualified host, resolved the label `example`,
  and `SubdomainTenantResolver(0)` resolved any apex label (4.0.1).
- The parameter name check accepted a trailing newline and one-part
  names, which PostgreSQL rejects unless they are built-in parameters
  (4.0.1).
- `DatabaseConnectionBridge` set the row-level security parameter with
  `set_config(…, true)`, which outside a transaction is gone before the
  next statement, so the policies saw no tenant (4.1.0; checked on
  PostgreSQL 16).
- `DatabaseConnectionBridge::reapplyIsolation()` applied the previous
  tenant after the registry was cleared, from the copy it kept (4.1.0).

**Security**

- `DatabaseConnectionHook` resets the session when the tenant is
  released (`RESET search_path`, or the parameter emptied), so a pooled
  connection never carries a tenant into the next request; the 4.1.0
  bridge never reset it.
- Exception messages and resolution traces no longer repeat request
  values: 9200 quoted the raw header value, so a credential sent in the
  tenant header by mistake reached the logs, and 9201 quoted hosts and
  paths (OWASP ASVS 5.0 V16.2.5, CWE-532).
- Hooks activated for a tenant are deactivated on the next `set()` or
  `clear()` even when the ContextStorage was cleared from outside (a
  queue between jobs).
- The registry, the resolver chain and `ResolveTenant` no longer change
  after construction (Spec V4.3.3 §12).

**Added**

- `Contract\TenantLoader`, `Contract\TenantIdentifierMapper`,
  `ValueObject\CurrentTenant`, `Registry\ProcessContextStorage`,
  `Configuration\TenancyConfiguration`, `Bridge\DatabaseConnectionHook`,
  `TenantRegistry::run()`, `DatabaseScope::searchPathSql()`,
  `TenantContext::MAX_SCHEMA_NAME_BYTES`.
- Quality gates through KaririCode Devkit 1.3.1 (ADR-011): PHPStan max
  on `src` and `tests`, Psalm level 1, PER-CS, complexity budgets,
  unit, integration and conformance suites, mutation testing, security
  and SBOM; CI on PHP 8.4 and 8.5. The QA tools left `require-dev`,
  which keeps only kariricode/database and nyholm/psr7, the packages
  the suites run against.
- ADR-008 to ADR-011; ADR-001 to ADR-007 amended; SPEC-001 rewritten;
  SECURITY.md, CONTRIBUTING.md and the QD-V433 quality record.

## [4.1.0] - 2026-10-04

The deep-reviewed 4.0.0 design with `DatabaseConnectionBridge` and
`DatabaseScope::isolationSqlWithBindings()` added (March 2026) and the
version set to 4.1.0 (October 2026); a component tarball, never tagged
or published. It kept `TenantAware`.

## [4.0.1] - 2026-09-29

Pre-release hardening of the 4.0.0 draft, in the 4.0.1 tarball; never
tagged or published. `TenantAware` was replaced by
`TenantLifecycleHook` on the registry, with rollback on a failed
activation (TN-9211) and every hook run on release (TN-9212); the
cache's `clear()` failed closed in tenant scope; invalid configuration
failed the boot (TN-9240); the configuration was read from the
configurator, then the `config` entry. Fixed: a duck-typed sandbox
service crashed the worker at boot (now `RuntimeSandboxAdapter`);
bridges kept the previous tenant, leaking it into the next request in
worker mode; `getMultiple()` returned prefixed keys and dropped missing
ones; the `:` separator PSR-16 reserves; slug strategies always failed
(now an identifier mapper); a loader's context for another tenant was
bound (TN-9231); PSR packages used directly were missing from
`require`; resolver order and names were ignored or dropped; error
bodies exposed resolver traces and tenant data; the parameter name was
not validated; IP hosts resolved as tenants; `metaValue()` replaced a
stored null; illegal `setMultiple()` keys were cast; about 40 PHPStan
max errors.

## [4.0.0] - 2026-03-08

The initial V4 draft, in a component tarball; never tagged or published.
