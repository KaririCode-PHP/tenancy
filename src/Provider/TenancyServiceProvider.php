<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Provider;

use KaririCode\Contract\Context\ContextStorage;
use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\Database\Contract\Connection;
use KaririCode\Runtime\Contract\Sandboxable;
use KaririCode\Runtime\Core\Sandbox\RequestSandbox;
use KaririCode\Tenancy\Core\Bootstrap\ResolveTenant;
use KaririCode\Tenancy\Integration\CacheTenantBridge;
use KaririCode\Tenancy\Integration\DatabaseConnectionHook;
use KaririCode\Tenancy\Integration\LogTenantBridge;
use KaririCode\Tenancy\Integration\OrmTenantBridge;
use KaririCode\Tenancy\Integration\RuntimeSandboxAdapter;
use KaririCode\Tenancy\Integration\RuntimeTenantBridge;
use KaririCode\Tenancy\Configuration\TenancyConfiguration;
use KaririCode\Tenancy\Contract\TenantIdentifierMapper;
use KaririCode\Tenancy\Contract\TenantLifecycleHook;
use KaririCode\Tenancy\Contract\TenantLoader;
use KaririCode\Tenancy\Contract\TenantResolver;
use KaririCode\Tenancy\Enum\ResolutionStrategy;
use KaririCode\Tenancy\Exception\ConfigurationException;
use KaririCode\Tenancy\Core\Middleware\TenantMiddleware;
use KaririCode\Tenancy\Core\Registry\ProcessContextStorage;
use KaririCode\Tenancy\Core\Registry\TenantRegistry;
use KaririCode\Tenancy\Core\Resolver\ChainTenantResolver;
use KaririCode\Tenancy\Core\Resolver\HeaderTenantResolver;
use KaririCode\Tenancy\Core\Resolver\JwtClaimTenantResolver;
use KaririCode\Tenancy\Core\Resolver\PathPrefixTenantResolver;
use KaririCode\Tenancy\Core\Resolver\SubdomainTenantResolver;
use KaririCode\Tenancy\Core\Scope\CacheScope;
use KaririCode\Tenancy\Core\Scope\DatabaseScope;
use KaririCode\Tenancy\Core\Scope\LogScope;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Psr\SimpleCache\CacheInterface;

// ── Provider: TenancyServiceProvider ─────────────────────────────────
// Registers the package in a kariricode/contract container.
// ─────────────────────────────────────────────────────────────────────

/**
 * Binds, as singletons, the registry, the scopes, the resolver chain
 * built from the configuration, ResolveTenant, the middleware, the
 * bridges and DatabaseConnectionHook. register() only binds; boot()
 * builds the registry (with its hooks), the database scope and the
 * resolver chain, so a wrong option or hook fails the boot instead of
 * the first request (ADR-007), and registers RuntimeSandboxAdapter with
 * kariricode/runtime's RequestSandbox when the runtime is installed and
 * the sandbox is bound (ADR-001).
 *
 * The application binds its tenant store as TenantLoader, and its
 * TenantIdentifierMapper when it resolves subdomains or path slugs. The
 * registry takes the ContextStorage the container has (the runtime's),
 * otherwise a ProcessContextStorage; the services take the container's
 * PSR-3 logger, otherwise none. The bridges wrap the container's PSR-16
 * cache, PSR-3 logger and kariricode/database Connection, so inject them
 * by class rather than rebinding those interfaces to them.
 *
 * Preconditions: register() before boot(), or boot() throws
 * ConfigurationException (9242); a container entry that is missing or
 * of the wrong type throws ConfigurationException (9241) when it is
 * resolved.
 *
 * Thread-safety: runs once, while the application boots.
 *
 * Side effects: register() adds bindings; boot() builds the registry,
 * its hooks and the resolver chain, and may register a sandbox service.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\DI\BindableContainer;
 * use KaririCode\Tenancy\Core\Resolver\ChainTenantResolver;
 * use KaririCode\Tenancy\Provider\TenancyServiceProvider;
 *
 * $container = new class implements BindableContainer {
 *     private array $factories = [];
 *     private array $services = [];
 *     public function get(string $id): mixed
 *     {
 *         return $this->services[$id] ??= ($this->factories[$id])();
 *     }
 *     public function has(string $id): bool
 *     {
 *         return isset($this->factories[$id]) || isset($this->services[$id]);
 *     }
 *     public function bind(
 *         string $abstract,
 *         callable|string|null $concrete,
 *         bool $singleton = false,
 *     ): void
 *     {
 *         $this->factories[$abstract] = $concrete;
 *     }
 *     public function instance(string $abstract, mixed $value): void
 *     {
 *         $this->services[$abstract] = $value;
 *     }
 * };
 *
 * $provider = new TenancyServiceProvider();
 * $provider->register($container);
 * $provider->boot();
 *
 * $chain = $container->get(ChainTenantResolver::class);
 * assert($chain->name() === 'chain(jwt(tenant_id), header(X-Tenant-ID))');
 * ```
 *
 * References: ADR-001; ADR-007; kariricode/contract DI\ServiceProvider.
 *
 * @api
 */
final class TenancyServiceProvider implements ServiceProvider
{
    private ?BindableContainer $container = null;

    public function __construct(private readonly TenancyConfiguration $configuration = new TenancyConfiguration()) {}

    #[\Override]
    public function register(BindableContainer $container): void
    {
        $this->container = $container;
        $configuration = $this->configuration;

        $container->bind(abstract: TenantRegistry::class, concrete: static fn(): TenantRegistry => new TenantRegistry(
            context: $container->has(ContextStorage::class) ? self::service($container, ContextStorage::class) : new ProcessContextStorage(),
            hooks: array_map(static fn(string $id): TenantLifecycleHook => self::hook($container, $id), $configuration->hooks),
        ), singleton: true);
        $container->bind(abstract: CacheScope::class, concrete: static fn(): CacheScope => new CacheScope(), singleton: true);
        $container->bind(abstract: LogScope::class, concrete: static fn(): LogScope => new LogScope(), singleton: true);
        $container->bind(abstract: DatabaseScope::class, concrete: static fn(): DatabaseScope => new DatabaseScope(
            strategy: $configuration->strategy,
            rlsParameter: $configuration->rlsParameter,
        ), singleton: true);
        $container->bind(abstract: ChainTenantResolver::class, concrete: static fn(): ChainTenantResolver => new ChainTenantResolver(
            resolvers: array_map(static fn(ResolutionStrategy $strategy): TenantResolver => self::resolver($strategy, $configuration), $configuration->resolvers),
            logger: self::logger($container),
        ), singleton: true);
        $container->bind(abstract: ResolveTenant::class, concrete: static fn(): ResolveTenant => new ResolveTenant(
            resolver: self::service($container, ChainTenantResolver::class),
            registry: self::service($container, TenantRegistry::class),
            loader: self::service($container, TenantLoader::class),
            identifierMapper: $container->has(TenantIdentifierMapper::class) ? self::service($container, TenantIdentifierMapper::class) : null,
            logger: self::logger($container),
        ), singleton: true);
        $container->bind(abstract: TenantMiddleware::class, concrete: static fn(): TenantMiddleware => new TenantMiddleware(
            resolveTenant: self::service($container, ResolveTenant::class),
            responseFactory: self::service($container, ResponseFactoryInterface::class),
            logger: self::logger($container),
        ), singleton: true);
        self::bridges($container);
    }

    /**
     * @throws ConfigurationException 9240 for an option out of range, 9241 for a wrong binding, 9242 before register()
     */
    #[\Override]
    public function boot(): void
    {
        $container = $this->container ?? throw ConfigurationException::bootBeforeRegister();

        // Fail fast: building these checks the options and the hooks now.
        $registry = self::service($container, TenantRegistry::class);
        self::service($container, DatabaseScope::class);
        self::service($container, ChainTenantResolver::class);

        if (interface_exists(Sandboxable::class) && $container->has(RequestSandbox::class)) {
            self::service($container, RequestSandbox::class)->register(RuntimeSandboxAdapter::SERVICE_ID, new RuntimeSandboxAdapter(new RuntimeTenantBridge($registry)));
        }
    }

    // ── Bindings ─────────────────────────────────────────────────────────

    private static function bridges(BindableContainer $container): void
    {
        $container->bind(abstract: OrmTenantBridge::class, concrete: static fn(): OrmTenantBridge => new OrmTenantBridge(
            scope: self::service($container, DatabaseScope::class),
            registry: self::service($container, TenantRegistry::class),
            logger: self::logger($container),
        ), singleton: true);
        $container->bind(abstract: CacheTenantBridge::class, concrete: static fn(): CacheTenantBridge => new CacheTenantBridge(
            inner: self::service($container, CacheInterface::class),
            scope: self::service($container, CacheScope::class),
            registry: self::service($container, TenantRegistry::class),
            logger: self::logger($container),
        ), singleton: true);
        $container->bind(abstract: LogTenantBridge::class, concrete: static fn(): LogTenantBridge => new LogTenantBridge(
            inner: self::service($container, LoggerInterface::class),
            scope: self::service($container, LogScope::class),
            registry: self::service($container, TenantRegistry::class),
        ), singleton: true);
        $container->bind(abstract: DatabaseConnectionHook::class, concrete: static fn(): DatabaseConnectionHook => new DatabaseConnectionHook(
            connection: self::service($container, Connection::class),
            scope: self::service($container, DatabaseScope::class),
            logger: self::logger($container),
        ), singleton: true);
    }

    private static function resolver(ResolutionStrategy $strategy, TenancyConfiguration $configuration): TenantResolver
    {
        return match ($strategy) {
            ResolutionStrategy::JwtClaim => new JwtClaimTenantResolver($configuration->jwtClaim),
            ResolutionStrategy::Header => new HeaderTenantResolver($configuration->header),
            ResolutionStrategy::Subdomain => new SubdomainTenantResolver($configuration->subdomainBaseParts),
            ResolutionStrategy::PathPrefix => new PathPrefixTenantResolver($configuration->pathSegment, $configuration->pathPrefix),
        };
    }

    // ── Resolution ───────────────────────────────────────────────────────

    private static function hook(BindableContainer $container, string $id): TenantLifecycleHook
    {
        return self::resolve(container: $container, id: $id, type: TenantLifecycleHook::class);
    }

    private static function logger(BindableContainer $container): LoggerInterface
    {
        return $container->has(LoggerInterface::class) ? self::service($container, LoggerInterface::class) : new NullLogger();
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private static function service(BindableContainer $container, string $id): object
    {
        return self::resolve(container: $container, id: $id, type: $id);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $type
     *
     * @return T
     */
    private static function resolve(BindableContainer $container, string $id, string $type): object
    {
        if (!$container->has($id)) {
            throw ConfigurationException::bindingMissing(id: $id, expectedType: $type);
        }

        /** @var mixed $service Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        $service = $container->get($id);

        return $service instanceof $type
            ? $service
            : throw ConfigurationException::bindingOfAnotherType(id: $id, expectedType: $type, givenType: get_debug_type($service));
    }
}
