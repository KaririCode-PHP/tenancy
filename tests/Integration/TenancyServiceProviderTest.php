<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Integration;

use ArrayObject;
use KaririCode\Contract\Context\ContextStorage;
use KaririCode\Database\Contract\Connection;
use KaririCode\Database\Contract\Result;
use KaririCode\Http\Core\Factory\HttpFactory;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Runtime\Core\Sandbox\RequestSandbox;
use KaririCode\Tenancy\Configuration\TenancyConfiguration;
use KaririCode\Tenancy\Contract\TenantIdentifierMapper;
use KaririCode\Tenancy\Contract\TenantLoader;
use KaririCode\Tenancy\Core\Bootstrap\ResolveTenant;
use KaririCode\Tenancy\Core\Middleware\TenantMiddleware;
use KaririCode\Tenancy\Core\Registry\ProcessContextStorage;
use KaririCode\Tenancy\Core\Registry\TenantRegistry;
use KaririCode\Tenancy\Core\Resolver\ChainTenantResolver;
use KaririCode\Tenancy\Core\Scope\CacheScope;
use KaririCode\Tenancy\Core\Scope\DatabaseIsolationStrategy;
use KaririCode\Tenancy\Core\Scope\DatabaseScope;
use KaririCode\Tenancy\Core\Scope\LogScope;
use KaririCode\Tenancy\Exception\ConfigurationException;
use KaririCode\Tenancy\Exception\TenancyCode;
use KaririCode\Tenancy\Integration\CacheTenantBridge;
use KaririCode\Tenancy\Integration\DatabaseConnectionHook;
use KaririCode\Tenancy\Integration\LogTenantBridge;
use KaririCode\Tenancy\Integration\OrmTenantBridge;
use KaririCode\Tenancy\Provider\TenancyServiceProvider;
use KaririCode\Tenancy\Tests\Support\MapIdentifierMapper;
use KaririCode\Tenancy\Tests\Support\MapLoader;
use KaririCode\Tenancy\Tests\Support\MemoryCache;
use KaririCode\Tenancy\Tests\Support\MemoryContainer;
use KaririCode\Tenancy\Tests\Support\RecordingHandler;
use KaririCode\Tenancy\Tests\Support\RecordingHook;
use KaririCode\Tenancy\Tests\Support\RecordingLogger;
use KaririCode\Tenancy\Tests\Support\Tenants;
use KaririCode\Tenancy\ValueObject\CurrentTenant;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Psr\SimpleCache\CacheInterface;

final class TenancyServiceProviderTest extends TestCase
{
    private MemoryContainer $container;

    protected function setUp(): void
    {
        $this->container = new MemoryContainer();
        $this->container->instance(TenantLoader::class, new MapLoader(Tenants::acme(), Tenants::globex()));
        $this->container->instance(ResponseFactoryInterface::class, new HttpFactory());
    }

    #[Test]
    public function registerBindsEveryServiceAsASingletonAndResolvesNothing(): void
    {
        $this->container->instance(TenantLoader::class, 'not resolved during register');

        (new TenancyServiceProvider())->register($this->container);

        self::assertSame(
            [
                TenantRegistry::class, CacheScope::class, LogScope::class, DatabaseScope::class, ChainTenantResolver::class,
                ResolveTenant::class, TenantMiddleware::class, OrmTenantBridge::class, CacheTenantBridge::class,
                LogTenantBridge::class, DatabaseConnectionHook::class,
            ],
            $this->container->singletons,
        );
    }

    #[Test]
    public function bootBeforeRegisterIsRefused(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(TenancyCode::BootBeforeRegister->value);

        (new TenancyServiceProvider())->boot();
    }

    #[Test]
    public function aRequestIsServedThroughTheContainersMiddleware(): void
    {
        $this->boot(new TenancyConfiguration());
        $registry = $this->service(TenantRegistry::class);
        $handler = new RecordingHandler($registry);

        $response = $this->service(TenantMiddleware::class)->process(new ServerRequest('GET', '/', ['X-Tenant-ID' => Tenants::ACME]), $handler);

        self::assertSame(204, $response->getStatusCode());
        self::assertSame('Acme', $handler->tenant?->name);
    }

    #[Test]
    public function theChainFollowsTheConfiguredOrderAndSettings(): void
    {
        $this->boot(TenancyConfiguration::fromConfig(['resolvers' => ['path_prefix', 'subdomain', 'jwt_claim', 'header'], 'path_prefix' => 'orgs', 'subdomain_base_parts' => 3, 'header' => 'X-Workspace', 'jwt_claim' => 'org']));

        self::assertSame('chain(path[2], subdomain, jwt(org), header(X-Workspace))', $this->service(ChainTenantResolver::class)->name());
    }

    #[Test]
    public function theApplicationsIdentifierMapperTranslatesSlugs(): void
    {
        $this->container->instance(TenantIdentifierMapper::class, new MapIdentifierMapper(['globex' => Tenants::GLOBEX]));
        $this->boot(TenancyConfiguration::fromConfig(['resolvers' => ['subdomain']]));

        $context = $this->service(ResolveTenant::class)->bootstrap(new ServerRequest('GET', 'https://globex.example.com/'));

        self::assertSame('Globex', $context->name);
    }

    #[Test]
    public function theRegistryTakesTheContainersContextStorage(): void
    {
        $storage = new ProcessContextStorage();
        $this->container->instance(ContextStorage::class, $storage);
        $this->boot(new TenancyConfiguration());

        $this->service(TenantRegistry::class)->set(Tenants::acme());

        self::assertSame('Acme', $storage->find(CurrentTenant::class)?->context?->name);
    }

    #[Test]
    public function withoutAContextStorageTheRegistryKeepsItsOwn(): void
    {
        $this->boot(new TenancyConfiguration());
        $registry = $this->service(TenantRegistry::class);

        $registry->set(Tenants::acme());

        self::assertSame('Acme', $registry->current()->name);
        self::assertFalse($this->container->has(ContextStorage::class));
    }

    #[Test]
    public function theServicesLogThroughTheContainersLogger(): void
    {
        $logger = new RecordingLogger();
        $this->container->instance(LoggerInterface::class, $logger);
        $this->boot(new TenancyConfiguration());

        $this->service(ResolveTenant::class)->bootstrap(new ServerRequest('GET', '/', ['X-Tenant-ID' => Tenants::ACME]));

        self::assertSame(['A resolver identified the tenant'], $logger->messages(LogLevel::DEBUG));
        self::assertSame(['Tenant bound'], $logger->messages(LogLevel::INFO));
    }

    #[Test]
    public function theBridgesWrapTheContainersServices(): void
    {
        $cache = new MemoryCache();
        $logger = new RecordingLogger();
        $this->container->instance(CacheInterface::class, $cache);
        $this->container->instance(LoggerInterface::class, $logger);
        $this->boot(TenancyConfiguration::fromConfig(['strategy' => 'query_condition']));
        $this->service(TenantRegistry::class)->set(Tenants::acme());

        $this->service(CacheTenantBridge::class)->set('plan', 'enterprise');
        $this->service(LogTenantBridge::class)->info('Invoice issued');

        self::assertSame(['t_' . Tenants::ACME . '.plan' => 'enterprise'], $cache->entries);
        self::assertSame(Tenants::ACME, $logger->entries[0]['context']['tenant_id']);
        self::assertSame(Tenants::ACME, $this->service(OrmTenantBridge::class)->tenantIdForQuery());
    }

    #[Test]
    public function aBindingOfTheWrongTypeIsReportedWhenItIsResolved(): void
    {
        $this->container->instance(CacheInterface::class, ['not', 'a', 'cache']);
        $this->boot(new TenancyConfiguration());

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(TenancyCode::InvalidBinding->value);
        $this->expectExceptionMessage('[TN_9241] The container entry "Psr\\\\SimpleCache\\\\CacheInterface" must be Psr\SimpleCache\CacheInterface; it is array.');

        $this->container->get(CacheTenantBridge::class);
    }

    #[Test]
    public function aMissingLoaderIsReportedWhenResolveTenantIsBuilt(): void
    {
        $container = new MemoryContainer();
        $provider = new TenancyServiceProvider();
        $provider->register($container);
        $provider->boot();

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(TenancyCode::InvalidBinding->value);
        $this->expectExceptionMessage('[TN_9241] The container entry "KaririCode\\\\Tenancy\\\\Contract\\\\TenantLoader" must be KaririCode\Tenancy\Contract\TenantLoader; it is not bound.');

        $container->get(ResolveTenant::class);
    }

    #[Test]
    #[Group('fail-closed')]
    public function anOptionOutOfRangeFailsTheBoot(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('The tenancy option "rls_parameter"');

        $this->boot(TenancyConfiguration::fromConfig(['strategy' => 'rls_parameter', 'rls_parameter' => 'tenant']));
    }

    #[Test]
    #[Group('fail-closed')]
    public function anEmptyChainFailsTheBoot(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('The tenancy option "resolvers" must name at least one resolver.');

        $this->boot(TenancyConfiguration::fromConfig(['resolvers' => []]));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aResolverSettingOutOfRangeFailsTheBoot(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('The tenancy option "path_segment" must be 2 or more when a path prefix is required.');

        $this->boot(TenancyConfiguration::fromConfig(['resolvers' => ['path_prefix'], 'path_segment' => 1]));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aHookTheContainerDoesNotHaveFailsTheBoot(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(TenancyCode::InvalidBinding->value);
        $this->expectExceptionMessage('[TN_9241] The container entry "app.search_hook" must be KaririCode\Tenancy\Contract\TenantLifecycleHook; it is not bound.');

        $this->boot(TenancyConfiguration::fromConfig(['hooks' => ['app.search_hook']]));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aHookOfTheWrongTypeFailsTheBoot(): void
    {
        $this->container->instance('app.search_hook', new \stdClass());

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('it is stdClass.');

        $this->boot(TenancyConfiguration::fromConfig(['hooks' => ['app.search_hook']]));
    }

    #[Test]
    public function theConfiguredHooksRunInOrder(): void
    {
        $journal = new ArrayObject();
        $this->container->instance('first', new RecordingHook('first', $journal));
        $this->container->instance('second', new RecordingHook('second', $journal));
        $this->boot(TenancyConfiguration::fromConfig(['hooks' => ['first', 'second']]));
        $registry = $this->service(TenantRegistry::class);

        $registry->set(Tenants::acme());
        $registry->clear();

        self::assertSame(['first+Acme', 'second+Acme', 'second-Acme', 'first-Acme'], $journal->getArrayCopy());
    }

    #[Test]
    public function withoutTheRuntimesSandboxNothingIsRegistered(): void
    {
        $this->boot(new TenancyConfiguration());

        self::assertFalse($this->container->has(RequestSandbox::class));
    }

    /**
     * T-02 of the 4.0.1 draft, end to end: request 1 serves Acme through
     * the middleware, with DatabaseConnectionHook on a pooled connection;
     * request 2 is a landlord request. The sandbox releases Acme between
     * them, so request 2 sees no tenant, no Acme cache keyspace and a
     * connection whose search_path was reset.
     */
    #[Test]
    #[Group('fail-closed')]
    public function aPersistentWorkerNeverCarriesATenantIntoTheNextRequest(): void
    {
        $statements = new ArrayObject();
        $sandbox = new RequestSandbox();
        $cache = new MemoryCache();
        $this->container->instance(RequestSandbox::class, $sandbox);
        $this->container->instance(CacheInterface::class, $cache);
        $this->container->instance(Connection::class, $this->connection($statements));
        $this->boot(TenancyConfiguration::fromConfig(['strategy' => 'schema_search_path', 'resolvers' => ['header'], 'hooks' => [DatabaseConnectionHook::class]]));
        $registry = $this->service(TenantRegistry::class);
        $tenantCache = $this->service(CacheTenantBridge::class);

        $snapshots = $sandbox->before();
        $this->service(TenantMiddleware::class)->process(new ServerRequest('GET', '/', ['X-Tenant-ID' => Tenants::ACME]), new RecordingHandler($registry));
        $tenantCache->set('report', 'acme data');
        $sandbox->after($snapshots);

        $snapshots = $sandbox->before();
        $landlord = new RecordingHandler($registry);
        $landlord->handle(new ServerRequest('GET', '/admin'));
        $sandbox->after($snapshots);

        self::assertNull($landlord->tenant);
        self::assertNull($tenantCache->get('report'));
        self::assertSame(['SET search_path TO "tenant_acme"', 'RESET search_path'], $statements->getArrayCopy());
    }

    #[Test]
    public function theDatabaseHookFollowsTheConfiguredStrategy(): void
    {
        $statements = new ArrayObject();
        $this->container->instance(Connection::class, $this->connection($statements));
        $this->boot(TenancyConfiguration::fromConfig(['strategy' => 'rls_parameter', 'rls_parameter' => 'my_app.tenant']));

        $this->service(DatabaseConnectionHook::class)->onTenantActivated(Tenants::acme());

        self::assertSame(DatabaseIsolationStrategy::RlsParameter, $this->service(DatabaseScope::class)->strategy);
        self::assertSame(['SELECT set_config(?, ?, false)'], $statements->getArrayCopy());
    }

    private function boot(TenancyConfiguration $configuration): void
    {
        $provider = new TenancyServiceProvider($configuration);
        $provider->register($this->container);
        $provider->boot();
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = $this->container->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }

    /** @param ArrayObject<int, string> $statements */
    private function connection(ArrayObject $statements): Connection
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('executeStatement')->willReturnCallback(static function (string $sql) use ($statements): int {
            $statements->append($sql);

            return 0;
        });
        $connection->method('executeQuery')->willReturnCallback(static function (string $sql) use ($statements): Result {
            $statements->append($sql);

            return self::createStub(Result::class);
        });

        return $connection;
    }
}
