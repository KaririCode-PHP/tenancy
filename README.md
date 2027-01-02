# KaririCode Tenancy

[![CI](https://github.com/KaririCode-PHP/tenancy/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/tenancy/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/tenancy)](https://packagist.org/packages/kariricode/tenancy)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.11.0-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.11.0)

Resolves the tenant of each request and isolates its database connections, caches and logs.

When one application serves many customers, every query, cache key and log
line has to belong to the right one, and a single forgotten filter shows one
customer's data to another. This library finds out which customer, or
*tenant*, a request is for, keeps that answer in one place for the whole
request, and applies it to the database session, the cache and the logs. With
it you build a SaaS product with a subdomain per customer, an API that takes
the tenant from the access token, a schema per customer or shared tables in
PostgreSQL, and background jobs that run for one tenant at a time.

It works in any PSR-15 application and with any PSR-16 cache and PSR-3
logger; it needs no framework and no running service of its own. The database
session isolation is for PostgreSQL.

## Contents

- [Overview](#overview)
- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Resolving the tenant](#resolving-the-tenant)
- [The registry and lifecycle hooks](#the-registry-and-lifecycle-hooks)
- [Database isolation](#database-isolation)
- [Cache and log isolation](#cache-and-log-isolation)
- [Worker mode](#worker-mode)
- [Middleware](#middleware)
- [Service provider and configuration](#service-provider-and-configuration)
- [Limits](#limits)
- [Errors](#errors)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Overview

A middleware runs in front of your handlers. It reads an identifier from the
request, asks your code for the tenant with that id, refuses a tenant that is
unknown or not active, and binds the tenant in a registry. Hooks then prepare
what depends on it, such as the database session, and decorators read it on
every call to the cache and the log. When the tenant is released, the hooks
undo their work.

| You want to … | Use | See |
|---|---|---|
| give each customer a subdomain or a path | the subdomain or path resolver, with a mapper from the name to the id | [Resolving the tenant](#resolving-the-tenant) |
| take the tenant from the access token, or from a gateway's header | the token claim and header resolvers, in a chain | [Resolving the tenant](#resolving-the-tenant) |
| keep each customer in a PostgreSQL schema, or in shared tables with row-level security | the database hook | [Database isolation](#database-isolation) |
| share one cache without mixing keys | the cache decorator | [Cache and log isolation](#cache-and-log-isolation) |
| see the tenant in every log entry | the log decorator | [Cache and log isolation](#cache-and-log-isolation) |
| switch a search index, a disk or a mailer with the tenant | a lifecycle hook of yours | [The registry and lifecycle hooks](#the-registry-and-lifecycle-hooks) |
| run a job or a command for one tenant | `TenantRegistry::run()` | [The registry and lifecycle hooks](#the-registry-and-lifecycle-hooks) |
| serve many tenants from one worker process | the release after each request | [Worker mode](#worker-mode) |

What stays in your application: the store of tenants, creating and migrating
their schemas, the row-level security policies, verifying the token, and
checking that the user belongs to the tenant.
[kariricode/authenticator](https://github.com/KaririCode-PHP/authenticator)
and [kariricode/authorization](https://github.com/KaririCode-PHP/authorization)
cover the last two.

## Features

- **Where the tenant comes from.** A header, a claim of the bearer token, the
  subdomain or the path, alone or in the order you choose. The first one that
  finds an identifier wins; when none does, the log says why each declined
  ([Resolving the tenant](#resolving-the-tenant),
  [ADR-002](docs/adr/ADR-002-tenant-resolution-as-a-chain.md)).
- **Ids and names.** A tenant id is a UUID. A mapper of yours turns anything
  else, such as a subdomain, into one
  ([ADR-004](docs/adr/ADR-004-identifier-mapping.md)).
- **Status.** Only an active tenant is served; a suspended, provisioning or
  terminated one gets a 403 ([Errors](#errors)).
- **The current tenant.** One registry gives the id, the name, the schema and
  your own metadata, anywhere in the request, and `run()` binds a tenant for
  one piece of work
  ([The registry and lifecycle hooks](#the-registry-and-lifecycle-hooks)).
- **Lifecycle hooks.** Run in order when a tenant is bound and in reverse when
  it is released; if one fails, the others are undone and no tenant is bound
  ([ADR-005](docs/adr/ADR-005-tenant-lifecycle-hooks.md)).
- **Cache and log.** A PSR-16 decorator that prefixes the keys and refuses to
  empty the store for everybody, and a PSR-3 decorator that adds the id and
  the name ([Cache and log isolation](#cache-and-log-isolation)).
- **Worker mode.** kariricode/runtime releases the tenant after every request;
  for FrankenPHP, RoadRunner, Swoole or a queue loop of your own, two calls do
  it ([Worker mode](#worker-mode)).
- **Wiring.** A service provider for a kariricode/contract container, with
  options that are checked when the application starts
  ([Service provider and configuration](#service-provider-and-configuration)).
- **Typed errors.** One code per failure, and an RFC 9457 answer that repeats
  nothing of the request ([Errors](#errors)).

Three ways to isolate the database, one per application:

| Strategy | Tenants are kept in | Applied by | Database |
|---|---|---|---|
| Schema per tenant (default) | a schema each | the hook, with `search_path` | PostgreSQL |
| Row-level security | shared tables, with policies you write | the hook, with a session parameter | PostgreSQL |
| Query condition | shared tables with a `tenant_id` column | your queries; the library gives the value | any |

## Requirements

| Requirement | Needed for |
|---|---|
| PHP ^8.4 | everything |
| `kariricode/contract` ^2.14.1, `kariricode/exception` ^3.0, PSR-3, 7, 15, 16 and 17 interfaces | everything (installed automatically) |
| a PSR-7 and PSR-17 implementation, such as kariricode/http | the requests, and the middleware's answers |
| `kariricode/database` ^5.0 (optional) | `DatabaseConnectionHook` |
| `kariricode/runtime` ^6.3 (optional) | the release of the tenant after each request of a persistent worker |

## Installation

```bash
composer require kariricode/tenancy
composer require kariricode/database   # for DatabaseConnectionHook
```

## Usage

A tenant store in memory, the middleware and a handler, in one file. It needs
a PSR-7 implementation; the example uses kariricode/http
(`composer require kariricode/http`):

```php
<?php

declare(strict_types=1);

require 'vendor/autoload.php';

use KaririCode\Http\Core\Factory\HttpFactory;
use KaririCode\Tenancy\Contract\TenantLoader;
use KaririCode\Tenancy\Core\Bootstrap\ResolveTenant;
use KaririCode\Tenancy\Core\Middleware\TenantMiddleware;
use KaririCode\Tenancy\Core\Registry\TenantRegistry;
use KaririCode\Tenancy\Core\Resolver\HeaderTenantResolver;
use KaririCode\Tenancy\ValueObject\TenantContext;
use KaririCode\Tenancy\ValueObject\TenantId;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class Customers implements TenantLoader
{
    private const array NAMES = ['0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e' => 'Acme Corp'];

    public function find(TenantId $id): ?TenantContext
    {
        $name = self::NAMES[$id->value] ?? null;

        return $name === null ? null : TenantContext::forTenant($id, $name);
    }
}

final class Welcome implements RequestHandlerInterface
{
    public function __construct(private TenantRegistry $tenants) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $response = (new HttpFactory())->createResponse(200);
        $response->getBody()->write('Hello, ' . $this->tenants->current()->name);

        return $response;
    }
}

$http = new HttpFactory();
$tenants = new TenantRegistry();
$middleware = new TenantMiddleware(new ResolveTenant(new HeaderTenantResolver(), $tenants, new Customers()), $http);
$request = $http->createServerRequest('GET', 'https://api.example.com/');

$answer = $middleware->process($request->withHeader('X-Tenant-ID', '0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e'), new Welcome($tenants));
assert($answer->getStatusCode() === 200);
assert((string) $answer->getBody() === 'Hello, Acme Corp');

$tenants->clear();   // the end of the request

assert($middleware->process($request, new Welcome($tenants))->getStatusCode() === 400);   // names no tenant
$unknown = $request->withHeader('X-Tenant-ID', '00000000-0000-4000-8000-000000000000');
assert($middleware->process($unknown, new Welcome($tenants))->getStatusCode() === 404);
```

In an application the loader reads your store of tenants:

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

And the chain takes the token's claim first, then the header:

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
another tenant is refused (9231) and not bound.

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
when the work throws, and when a hook refuses the new tenant (9211). If a
release or a rollback fails, nothing stays bound: recycle the worker.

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
| `SchemaSearchPath` | one schema per tenant, reached through `search_path`; the schema name is quoted | PostgreSQL |
| `RlsParameter` | shared tables with row-level security policies that read `app.tenant_id` | PostgreSQL |
| `QueryCondition` | a `tenant_id` column and `WHERE tenant_id = ?` on every query | any |

`DatabaseConnectionHook` sets the session of a kariricode/database
connection when a tenant is activated and resets it on release, so the next
request does not find the tenant. End every transaction before a tenant is
released: PostgreSQL undoes the reset when a transaction that was open at that
moment is rolled back, and the session has the tenant again. So a release inside
a transaction that began after the tenant was bound throws 9212, with 9213 as its
cause: nothing is bound, and the worker has to be recycled. `run()` inside a
transaction that was open with no tenant bound is allowed:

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

PostgreSQL does not apply the policies to superusers, to roles with
`BYPASSRLS` or, unless the table has `FORCE ROW LEVEL SECURITY`, to the owner
of the table: connect the application with another role.

After the release the parameter is empty and the policy matches no
tenant. After a reconnect, activate again with the current tenant
(`$hook->onTenantActivated($registry->current())`), or let
kariricode/database's `TenancyMiddleware` set the search path when the
session opens (it adds `public` to it).

Behind a transaction-mode pooler, sessions are shared: do not use the hook.
Run `OrmTenantBridge::isolationStatement()` first in each transaction instead.
It gives a `SET LOCAL search_path` or a `SET LOCAL` of the parameter, and both
end with the transaction. Outside a transaction `SET LOCAL` has no effect:
PostgreSQL only gives a warning, and the queries run without the tenant. So
every query of a tenant must be inside a transaction that starts with this
statement ([ADR-014](docs/adr/ADR-014-the-isolation-statement-ends-with-its-transaction.md)).

For `QueryCondition`, `OrmTenantBridge::tenantIdForQuery()` gives the value of
the condition.

`TenantContext` refuses schema names that PostgreSQL would cut (over 63
bytes), which could give two tenants one schema, and the name `$user`, which
PostgreSQL reads as the schema of the account. It does not refuse names that
begin with `pg_`. PostgreSQL keeps them for itself: give none to a tenant,
because `pg_temp`, for one, does not separate tenants that share a connection.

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

## Middleware

`TenantMiddleware` hands the request on once a tenant is bound and
answers otherwise with an RFC 9457 problem document; the exception goes
to the PSR-3 log, never to the client. The statuses and codes are in
[Errors](#errors):

```json
{"type": "about:blank", "title": "Not Found", "status": 404, "detail": "The tenant was not found.", "code": "TN_9202"}
```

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

kariricode/framework boots `TenancyServiceProvider` without being told: the
package declares it under `extra.kariricode.providers` of its
composer.json, and `PackageManifest` reads it from the installed
packages. An application that needs another configuration passes its own
instance to `PackageManifest::providers()`, which takes the place of the
declared one. Use version 6.6.0 of the framework or later: up to 6.5.0 it needs
`kariricode/exception` 2.x and cannot be installed with this version of the package.

### From kariricode/configurator

The package declares no `ConfigProvider`: the constructor of
`TenancyConfiguration` holds the only defaults. Pass the section an
application keeps under `tenancy`, or an empty array when there is none:
`TenancyConfiguration::fromConfig($config->get('tenancy', []))`. Unknown
options and wrongly typed values are refused (`ConfigurationException`).
`register()` opens no database connection: the kariricode/database
`Connection` is resolved only when `DatabaseConnectionHook` is first built,
which `boot()` does when the hook is listed in `hooks`.

## Limits

- Resolving a tenant does not authorize the caller. The token claim is read without verifying the signature, and by default a request whose token names no tenant may name one in the `X-Tenant-ID` header: authenticate first, let only your gateway set the header or take it out of the chain, and check that the user belongs to the tenant ([SECURITY.md](SECURITY.md#hardening-checklist-for-applications)).
- With the default configuration nothing isolates the database: `hooks` is empty. Add `DatabaseConnectionHook` to it, or run the statement of `OrmTenantBridge` first in each transaction; that statement has no effect outside a transaction ([Service provider and configuration](#service-provider-and-configuration)).
- `DatabaseConnectionHook` knows the transactions of the kariricode/database connection, not a savepoint made with `createSavepoint()` or in SQL, nor a second one of the same level after the one in which the tenant was bound ended: release the tenant outside them. A tenant bound inside a transaction that is rolled back while it is still bound is off the session: use `run()`, which releases it first. The hook acts on one session: with a connection that sends reads to replicas, such as kariricode/database's `ReadWriteConnection`, the primary and the replica do not both get the tenant, nor the reset ([Database isolation](#database-isolation)).
- With cache prefixes of your own, no prefix may begin with another one followed by the separator: the key `eu.plan` of the prefix `acme` is the key `plan` of the prefix `acme.eu`. The default prefixes, `t_{id}`, cannot overlap.
- The query condition is not added for you: a query without `tenant_id = ?` reads every tenant.
- Without a `ContextStorage` of your runtime, the registry keeps one tenant for the whole process. Hooks change process-wide resources in any case, so requests interleaved in coroutines cannot use them ([ADR-009](docs/adr/ADR-009-the-requests-tenant-in-the-context-storage.md)).
- Every request that passes the middleware must name a tenant; leave it off the routes that serve none, such as a sign-up page or a health check.
- The cache of one tenant cannot be emptied at once: `clear()` with a tenant bound does nothing and returns false ([ADR-006](docs/adr/ADR-006-cache-clear-fails-closed.md)).
- An error of your tenant store, such as a lost connection, is not a `TenancyException`: the middleware lets it pass to your error handler.
- A tenant header sent more than once is not resolved: a proxy may append its value after the client's, and trusting the first would trust the client ([ADR-002](docs/adr/ADR-002-tenant-resolution-as-a-chain.md)).
- `TenantMiddleware` does not release the tenant when the handler returns, so a streamed body can still read through the bridges; in worker mode the runtime's request sandbox releases it, and without kariricode/runtime the application must ([ADR-001](docs/adr/ADR-001-worker-mode-reset-through-the-runtime-sandbox.md)).
- Database, cache and log isolation work through the scopes and bridges you wire; nothing isolates a service the bridges do not cover ([ADR-003](docs/adr/ADR-003-scopes-and-bridges.md)).

## Errors

Every exception implements `TenancyException`, carries a code from TN
9200–9299 and belongs to one kariricode/contract family:

| Code | Exception | Family | HTTP |
|---|---|---|---|
| 9200, 9201 | `TenantResolutionException` (not a UUID, no tenant in the request) | Protocol | 400 |
| 9202 | `TenantNotFoundException` | NotFound | 404 |
| 9203 | `TenantNotActiveException` | PermissionDenied (and Validation until 6.0.0, ADR-012, ADR-013) | 403 |
| 9210–9212 | `TenantLifecycleException` (no tenant bound, a hook failed) | Runtime | 500 |
| 9213 | `TenantHeldByTransactionException` (a release that a rollback can undo; the cause of a 9212) | Runtime | 500 |
| 9220 | `UnsupportedSubjectException` | Validation | — |
| 9221 | `InvalidCacheKeyException` (also PSR-16's `InvalidArgumentException`) | Validation | — |
| 9222, 9223 | `InvalidTenantContextException` (schema name, cache prefix) | Validation | 500, when your loader builds the context |
| 9231 | `TenantLoaderException` (another tenant's context) | Runtime | 500 |
| 9240–9242 | `ConfigurationException` (option, binding, boot order) | Configuration | — |

Messages name tenant ids, statuses, options and types, never request
values. Each named constructor states one rule, and what a handler needs
is in typed properties: `$tenantId`, `$status`, `$strategy`, `$trace`
(why each resolver declined), `$option`, `$serviceId`, `$expectedType`,
`$givenType`, `$scope`, `$resolvedId` and `$loadedId` (ADR-013).

## Conformance

This revision declares KaririCode Specification 4.11.0, ARFA 1.3 level 1 and ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`). Its quality record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.11.0 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 2 |
| Error codes | TN 9200–9299 |

## Compatibility

The 45 public types tagged `@api` are covered: within 5.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.11.0 §32.3). Message texts, performance and cache or serialized formats are not part of the promise.

5.4.0 makes one exception, for security: `DatabaseConnectionHook` refuses to release a tenant inside a transaction that began after the tenant was bound ([ADR-010](docs/adr/ADR-010-database-connection-hook.md)). End every transaction before the release.

5.3.0 makes three exceptions, the first two for security and the last one to correct a wrong result:

- The isolation statement for `SchemaSearchPath` ends with its transaction, so it has no effect outside one. Up to 5.2.2 it stayed on the connection ([ADR-014](docs/adr/ADR-014-the-isolation-statement-ends-with-its-transaction.md)).
- `TenantContext` refuses the schema name `$user` ([ADR-015](docs/adr/ADR-015-the-schema-name-of-the-account-is-refused.md)).
- `SubdomainTenantResolver` gives no tenant for an IP address with a trailing dot, or for a host whose first label is empty ([ADR-002](docs/adr/ADR-002-tenant-resolution-as-a-chain.md)).

## Development

The commands run on [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit):
install once the `kcode` release that `.github/workflows/ci.yml` pins by
version and SHA-256. `require-dev` holds only the KaririCode packages the
suites run against.

```bash
composer install     # the runtime and the packages the suites use, from composer.lock
kcode init           # the toolchain pinned in devkit.php, into .kcode/
composer check       # style, PHPStan, Psalm, complexity, the three suites, mutation
composer security    # validate, audit of both locks, secret scan, fail-closed tests
composer sbom        # CycloneDX 1.5 to sbom.cdx.json
composer perf-cachegrind  # the request lane's instructions, with OPcache and with JIT (needs Valgrind; ADR-013)
```

[CONTRIBUTING.md](CONTRIBUTING.md) lists every gate and its threshold.

## Documentation

- [SPEC-001: kariricode/tenancy](docs/spec/SPEC-001-tenancy.md)
- [Architecture decision records](docs/adr) (15)
- [QD-V4110-COMPLIANCE: kariricode/tenancy 5.4.0](docs/quality/QD-V4110-COMPLIANCE.md)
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

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for the setup and the code rules.
Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/tenancy/issues); pull requests
must pass `composer check`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
