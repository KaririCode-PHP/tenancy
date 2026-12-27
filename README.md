# KaririCode Tenancy

[![CI](https://github.com/KaririCode-PHP/tenancy/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/tenancy/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/tenancy)](https://packagist.org/packages/kariricode/tenancy)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.8.1-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.8.1)

Resolves the tenant of each request and isolates its database connections, caches and logs.

Multi-tenancy for PHP 8.4. Each request's tenant is found in a header,
a bearer token claim, the subdomain or the path, through a chain whose
order you choose. It is bound in the kariricode/contract
`ContextStorage`, so each request, coroutine or fiber sees its own, and
released after the request. Lifecycle hooks follow every switch and roll
back when one fails. PostgreSQL connections are confined to the tenant's
schema or row-level security parameter, PSR-16 caches to its keyspace,
and PSR-3 log entries carry it. A PSR-15 middleware answers requests
whose tenant cannot be bound, and a service provider wires everything.

## Contents

- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Resolving the tenant](#resolving-the-tenant)
- [The registry and lifecycle hooks](#the-registry-and-lifecycle-hooks)
- [Database isolation](#database-isolation)
- [Cache and log isolation](#cache-and-log-isolation)
- [Worker mode](#worker-mode)
- [Middleware and errors](#middleware-and-errors)
- [Service provider and configuration](#service-provider-and-configuration)
- [Limits](#limits)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Features

- **Resolvers in a chain**: header, JWT claim, subdomain and path
  prefix, in the order you choose; the first that finds a tenant wins,
  and a miss explains itself without repeating request data (ADR-002).
- **Ids or slugs**: tenant ids are canonical UUIDs; a mapper turns
  subdomain labels and path slugs into ids (ADR-004).
- **Bound per request**: the tenant lives in the `ContextStorage`, and
  the bridges read it on every call (ADR-009).
- **Lifecycle hooks**: activated in order and deactivated in reverse on
  every switch, from the middleware, the worker sandbox or a job; a
  failure rolls back and binds nothing (ADR-005).
- **Database isolation**: a schema per tenant (`search_path`) or shared
  tables with row-level security, set on the session by
  `DatabaseConnectionHook` for kariricode/database connections and reset
  on release; or a `tenant_id = ?` condition for any database (ADR-010).
- **Cache and log isolation**: a PSR-16 decorator that keeps each tenant
  in its keyspace and refuses to flush them all, and a PSR-3 decorator
  that tags entries (ADR-003, ADR-006).
- **Worker mode**: the tenant is released after every request of a
  kariricode/runtime worker, and nothing carries over (ADR-001).
- **Fails closed**: an unknown option fails the boot, a loader that
  returns another tenant binds nothing, errors reach clients as fixed
  problem documents.

## Requirements

PHP 8.4 or later. kariricode/runtime, when installed, releases the
tenant after each request of a persistent worker.

## Installation

```bash
composer require kariricode/tenancy
composer require kariricode/database   # for DatabaseConnectionHook
```

## Usage

The application tells the package how to find a tenant by id:

```php
use KaririCode\Tenancy\Contract\TenantLoader;
use KaririCode\Tenancy\Enum\TenantStatus;
use KaririCode\Tenancy\ValueObject\TenantContext;
use KaririCode\Tenancy\ValueObject\TenantId;

final readonly class TenantStore implements TenantLoader
{
    public function __construct(private TenantRows $rows) {}

    public function find(TenantId $id): ?TenantContext
    {
        $row = $this->rows->byId($id->value);

        return $row === null ? null : TenantContext::forTenant($id, $row['name'], TenantStatus::from($row['status']), $row['schema']);
    }
}
```

Then each request is resolved, checked and bound:

```php
// illustrative — TenantStore and $rows are your application's
use KaririCode\Tenancy\Core\Bootstrap\ResolveTenant;
use KaririCode\Tenancy\Core\Middleware\TenantMiddleware;
use KaririCode\Tenancy\Core\Registry\TenantRegistry;
use KaririCode\Tenancy\Core\Resolver\ChainTenantResolver;
use KaririCode\Tenancy\Core\Resolver\HeaderTenantResolver;
use KaririCode\Tenancy\Core\Resolver\JwtClaimTenantResolver;

$registry = new TenantRegistry();   // or new TenantRegistry($runtimeContextStorage)
$resolveTenant = new ResolveTenant(
    new ChainTenantResolver([new JwtClaimTenantResolver(), new HeaderTenantResolver()]),
    $registry,
    new TenantStore($rows),
);

$pipeline->pipe(new TenantMiddleware($resolveTenant, $responseFactory, $logger));

// anywhere in the request:
$registry->current()->name;   // 'Acme Corp'
```

Identifying the tenant does not authorize the caller: check that the
authenticated principal belongs to it (SPEC-001 §9.3).

## Resolving the tenant

| Resolver | Reads | Yields |
|---|---|---|
| `HeaderTenantResolver` | one header, `X-Tenant-ID` by default; a header sent twice is not resolved | an id |
| `JwtClaimTenantResolver` | a claim of the `Authorization: Bearer` token, `tenant_id` by default, decoded after the authentication layer verified the signature | an id |
| `SubdomainTenantResolver` | the first label of the host beyond the base domain (2 labels by default, 3 for `*.example.com.br`); IP hosts never | a slug |
| `PathPrefixTenantResolver` | a path segment, `/tenants/{id}` by default | a slug or an id |
| `ChainTenantResolver` | each resolver in order; the first found result wins | — |

Without a mapper, the raw value must be a canonical UUID. Slugs need a
`TenantIdentifierMapper`, which decides for every strategy and returns
null for an unknown identifier:

```php
// illustrative — TenantRows, TenantStore and $registry are your application's
use KaririCode\Tenancy\Contract\TenantIdentifierMapper;
use KaririCode\Tenancy\Core\Bootstrap\ResolveTenant;
use KaririCode\Tenancy\Core\Resolver\ChainTenantResolver;
use KaririCode\Tenancy\Core\Resolver\SubdomainTenantResolver;
use KaririCode\Tenancy\Enum\ResolutionStrategy;
use KaririCode\Tenancy\ValueObject\TenantId;

final readonly class SlugMapper implements TenantIdentifierMapper
{
    public function __construct(private TenantRows $rows) {}

    public function find(string $identifier, ResolutionStrategy $strategy): ?TenantId
    {
        $id = match ($strategy) {
            ResolutionStrategy::Subdomain, ResolutionStrategy::PathPrefix => $this->rows->idForSlug($identifier),
            default => $identifier,
        };

        return $id === null ? null : TenantId::fromString($id);
    }
}

$resolveTenant = new ResolveTenant(new ChainTenantResolver([new SubdomainTenantResolver()]), $registry, new TenantStore($rows), new SlugMapper($rows));
```

The loader must return the context of the id it receives; a context of
another tenant is refused (9231) and nothing is bound.

## The registry and lifecycle hooks

`TenantRegistry` binds and releases the tenant. Services that follow
switches implement `TenantLifecycleHook`; the registry calls them on
every transition, whoever drives it:

```php
// illustrative — SearchClient and the context storage are your application's
use KaririCode\Tenancy\Contract\TenantLifecycleHook;
use KaririCode\Tenancy\Core\Registry\TenantRegistry;
use KaririCode\Tenancy\ValueObject\TenantContext;

final readonly class SearchIndexHook implements TenantLifecycleHook
{
    public function __construct(private SearchClient $search) {}

    public function onTenantActivated(TenantContext $context): void
    {
        $this->search->useIndex('tenant_' . $context->id->value);
    }

    public function onTenantDeactivated(TenantContext $previous): void
    {
        $this->search->useIndex(null);
    }
}

$registry = new TenantRegistry($contextStorage, hooks: [$connectionHook, new SearchIndexHook($search)]);
```

Activation runs in order; if a hook fails, the hooks already activated
are deactivated in reverse and nothing is bound (9211). Release runs
every hook in reverse even when some fail, and nothing stays bound
(9212: recycle the worker). Jobs and commands bind a tenant for their
work with `run()`, which restores the previous binding afterwards, also
when the work throws:

```php
// illustrative — $registry is the registry of the setup above
$registry->run($tenant, static fn(TenantContext $tenant): int => $job->handle());
```

Hooks change process-wide resources (a pooled connection's session), so
they assume one request at a time per process, as kariricode/runtime
serves them.

## Database isolation

| Strategy | Isolation | Database |
|---|---|---|
| `SchemaSearchPath` | one schema per tenant: `SET search_path TO "{schema}"`, the name quoted | PostgreSQL |
| `RlsParameter` | shared tables with row-level security policies that read `app.tenant_id` | PostgreSQL |
| `QueryCondition` | a `tenant_id` column and `WHERE tenant_id = ?` on every query | any |

`DatabaseConnectionHook` sets the session of a kariricode/database
connection when a tenant is activated and resets it on release, so a
pooled connection never carries a tenant into the next request:

```php
// illustrative — needs your database connection
use KaririCode\Tenancy\Core\Scope\DatabaseIsolationStrategy;
use KaririCode\Tenancy\Core\Scope\DatabaseScope;
use KaririCode\Tenancy\Integration\DatabaseConnectionHook;

$hook = new DatabaseConnectionHook($connection, new DatabaseScope(DatabaseIsolationStrategy::RlsParameter));
// activation: SELECT set_config('app.tenant_id', '{id}', false), bound
// release:    SELECT set_config('app.tenant_id', '', false)
```

```sql
ALTER TABLE orders ENABLE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON orders USING (tenant_id::text = current_setting('app.tenant_id', true));
```

After the release the parameter is empty and the policy matches no
tenant. After a reconnect, activate again with the current tenant
(`$hook->onTenantActivated($registry->current())`), or let
kariricode/database's `TenancyMiddleware` set the search path when the
session opens (it adds `public` to it). With a transaction-mode pooler,
sessions are shared: run `OrmTenantBridge::isolationStatement()` (`SET
LOCAL …`) first in each transaction instead. For `QueryCondition`,
`OrmTenantBridge::tenantIdForQuery()` gives the value of the condition.

`TenantContext` refuses schema names PostgreSQL would cut (over 63
bytes), which could give two tenants one schema.

## Cache and log isolation

```php
// illustrative — needs your PSR-16 cache and logger
use KaririCode\Tenancy\Core\Scope\CacheScope;
use KaririCode\Tenancy\Core\Scope\LogScope;
use KaririCode\Tenancy\Integration\CacheTenantBridge;
use KaririCode\Tenancy\Integration\LogTenantBridge;

$cache = new CacheTenantBridge($psr16, new CacheScope(), $registry);
$cache->set('plan', 'enterprise');   // inner key 't_{id}.plan'

$log = new LogTenantBridge($psr3, new LogScope(), $registry);
$log->info('Invoice issued', ['invoice' => 42]);   // + tenant_id, tenant_name
```

Both read the registry on every call: with no tenant bound, keys and
entries pass unchanged. `getMultiple()` answers every key under your
own key. `clear()` with a tenant bound returns false and logs a
warning instead of evicting every tenant (PSR-16 cannot flush one
prefix); landlord code flushes the store. Inject the bridges by class:
binding `CacheInterface` or `LoggerInterface` to them would wrap them in
themselves.

## Worker mode

With kariricode/runtime installed and its `RequestSandbox` bound,
`TenancyServiceProvider::boot()` registers `RuntimeSandboxAdapter`: the
sandbox releases the tenant after every request, which deactivates the
hooks, and the bridges keep no copy, so the next request starts with no
tenant. Other worker loops call `RuntimeTenantBridge::snapshot()` before
a request and `restore()` after it. The middleware leaves the tenant
bound when the handler returns, because a streamed body may still read
through the bridges.

## Middleware and errors

`TenantMiddleware` hands the request on once a tenant is bound and
answers otherwise with an RFC 9457 problem document; the exception goes
to the PSR-3 log, never to the client:

```json
{"type": "about:blank", "title": "Not Found", "status": 404, "detail": "The tenant was not found.", "code": "TN_9202"}
```

Every exception implements `TenancyException`, carries a code from TN
9200–9299 and belongs to one kariricode/contract family:

| Code | Exception | Family | HTTP |
|---|---|---|---|
| 9200, 9201 | `TenantResolutionException` (not a UUID, no tenant in the request) | Protocol | 400 |
| 9202 | `TenantNotFoundException` | NotFound | 404 |
| 9203 | `TenantNotActiveException` | PermissionDenied (and Validation until 6.0.0, ADR-012, ADR-013) | 403 |
| 9210–9212 | `TenantLifecycleException` (no tenant bound, a hook failed) | Runtime | 500 |
| 9220 | `UnsupportedSubjectException` | Validation | — |
| 9221 | `InvalidCacheKeyException` (also PSR-16's `InvalidArgumentException`) | Validation | — |
| 9222, 9223 | `InvalidTenantContextException` (schema name, cache prefix) | Validation | — |
| 9231 | `TenantLoaderException` (another tenant's context) | Runtime | 500 |
| 9240–9242 | `ConfigurationException` (option, binding, boot order) | Configuration | — |

Messages name tenant ids, statuses, options and types, never request
values. Each named constructor states one rule, and what a handler needs
is in typed properties: `$tenantId`, `$status`, `$strategy`, `$trace`
(why each resolver declined), `$option`, `$serviceId`, `$expectedType`,
`$givenType`, `$scope`, `$resolvedId` and `$loadedId` (ADR-013).

## Service provider and configuration

```php
// illustrative — needs your container
use KaririCode\Tenancy\Configuration\TenancyConfiguration;
use KaririCode\Tenancy\Provider\TenancyServiceProvider;

$container->bind(TenantLoader::class, static fn(): TenantLoader => new TenantStore($rows), singleton: true);

$provider = new TenancyServiceProvider(TenancyConfiguration::fromConfig([
    'strategy' => 'rls_parameter',
    'resolvers' => ['jwt_claim', 'header'],
    'hooks' => [DatabaseConnectionHook::class],
]));
$provider->register($container);
$provider->boot();
```

| Option | Default | Values |
|---|---|---|
| `strategy` | `schema_search_path` | `rls_parameter`, `query_condition` |
| `rls_parameter` | `app.tenant_id` | a two-part custom PostgreSQL parameter |
| `resolvers` | `['jwt_claim', 'header']` | also `subdomain`, `path_prefix`, in chain order |
| `header` | `X-Tenant-ID` | |
| `jwt_claim` | `tenant_id` | |
| `subdomain_base_parts` | `2` | 1 or more |
| `path_segment` | `2` | 1 or more; 2 or more with a prefix |
| `path_prefix` | `tenants` | null disables the check |
| `hooks` | `[]` | container ids of `TenantLifecycleHook` services |

`fromConfig()` refuses an unknown option or a wrong type, and `boot()`
builds the registry, its hooks and the resolver chain, so a mistake
fails the boot, not the first request (9240, 9241). The provider binds
the registry, the scopes, the chain, `ResolveTenant`, the middleware,
the bridges and `DatabaseConnectionHook`; it takes the container's
`ContextStorage`, PSR-3 logger, PSR-16 cache, PSR-17 response factory,
kariricode/database `Connection` and `TenantIdentifierMapper` when it
has them. SPEC-001 §7 is the full reference.

kariricode/framework 6.1 boots `TenancyServiceProvider` without being told: the
package declares it under `extra.kariricode.providers` of its
composer.json, and `PackageManifest` reads it from the installed
packages. An application that needs another configuration passes its own
instance to `PackageManifest::providers()`, which takes the place of the
declared one.

## Limits

- A tenant header sent more than once is not resolved: a proxy may append its value after the client's, and trusting the first would trust the client ([ADR-002](docs/adr/ADR-002-tenant-resolution-as-a-chain.md)).
- `TenantMiddleware` does not release the tenant when the handler returns, so a streamed body can still read through the bridges; in worker mode the runtime's request sandbox releases it, and without kariricode/runtime the application must ([ADR-001](docs/adr/ADR-001-worker-mode-reset-through-the-runtime-sandbox.md)).
- Database, cache and log isolation work through the scopes and bridges you wire; nothing isolates a service the bridges do not cover ([ADR-003](docs/adr/ADR-003-scopes-and-bridges.md)).

## Conformance

This revision declares KaririCode Specification 4.8.1, ARFA 1.3 level 1 and ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`). Its quality record, measured on the CI run of the revision, is [QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md); the records of earlier versions stay in [docs/quality](docs/quality).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.8.1 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 2 |
| Error codes | TN 9200–9299 |

## Compatibility

The 44 public types tagged `@api` are covered: within 5.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.8.1 §32.3). Message texts, performance and cache or serialized formats are not part of the promise.

## Development

The quality gates run through KaririCode Devkit (`kcode` 1.14.0), with
the configs committed at the root; there is no QA tool in `require-dev`
(only kariricode/database and kariricode/http, which the suites run
against), no Docker and no Makefile.

```bash
composer install     # the runtime and the packages the suites use, from composer.lock
kcode init           # the toolchain pinned in devkit.php, into .kcode/
composer check       # style, PHPStan, Psalm, complexity, the three suites, mutation
composer security    # validate, audit of both locks, secret scan
composer sbom        # CycloneDX 1.5 to sbom.cdx.json
composer perf-cachegrind  # the request lane's instructions, with OPcache and with JIT, where Valgrind is installed
```

| Gate | Result |
|---|---|
| Tests | unit, integration and conformance suites; 100 % of lines covered |
| Static analysis | PHPStan level max (strict and PHPUnit rules), Psalm error level 1 |
| Mutation testing | MSI recorded in [QD-V480](docs/quality/QD-V480-COMPLIANCE.md) |
| Instruction counts | the lane `tenancy-resolve` within 1% of [its baseline](tools/quality/devkit-instructions.json), where Valgrind is installed (ADR-013) |
| Complexity | cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4, cognitive ≤ 15 |

[CONTRIBUTING.md](CONTRIBUTING.md) lists every gate; design decisions are
in [docs/adr](docs/adr), the specification in [docs/spec](docs/spec).

## Documentation

- [SPEC-001: kariricode/tenancy 5.0.0](docs/spec/SPEC-001-tenancy.md)
- [Architecture decision records](docs/adr) (13)
- [QD-V480-COMPLIANCE: kariricode/tenancy](docs/quality/QD-V480-COMPLIANCE.md)
- [QD-V460-COMPLIANCE: kariricode/tenancy](docs/quality/QD-V460-COMPLIANCE.md)
- [QD-V433-COMPLIANCE: kariricode/tenancy 4.2.0](docs/quality/QD-V433-COMPLIANCE.md)

## Security

Resolution identifies the tenant; the application authorizes the
principal and verifies the token's signature. See
[SECURITY.md](SECURITY.md) for the threat model and the ASVS 5.0
mapping, and SPEC-001 §9 for the fail-closed cases.

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes;
please do not open a public issue.

### From kariricode/configurator

The package declares no `ConfigProvider`: the constructor of
`TenancyConfiguration` holds the only defaults. Pass the section an
application keeps under `tenancy`, or an empty array when there is none:
`TenancyConfiguration::fromConfig($config->get('tenancy', []))`. Unknown
options and wrongly typed values are refused (`ConfigurationException`).
`register()` and `boot()` open no database connection: the kariricode/database
`Connection` is resolved only when `DatabaseConnectionHook` is first built.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for the setup and the code rules.
Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/tenancy/issues); pull requests
must pass `composer check`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
