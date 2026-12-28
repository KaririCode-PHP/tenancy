<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Unit\Integration;

use KaririCode\Database\Contract\Connection;
use KaririCode\Database\Contract\Result;
use KaririCode\Tenancy\Integration\DatabaseConnectionHook;
use KaririCode\Tenancy\Core\Registry\TenantRegistry;
use KaririCode\Tenancy\Core\Scope\DatabaseIsolationStrategy;
use KaririCode\Tenancy\Core\Scope\DatabaseScope;
use KaririCode\Tenancy\Tests\Support\RecordingLogger;
use KaririCode\Tenancy\Tests\Support\Tenants;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

final class DatabaseConnectionHookTest extends TestCase
{
    /** @var list<array{string, list<mixed>}> */
    private array $statements = [];

    private RecordingLogger $logger;

    protected function setUp(): void
    {
        $this->logger = new RecordingLogger();
    }

    #[Test]
    public function schemaIsolationSetsAndResetsTheSearchPath(): void
    {
        $hook = $this->hook(new DatabaseScope());

        $hook->onTenantActivated(Tenants::acme());
        $hook->onTenantDeactivated(Tenants::acme());

        self::assertSame([['SET search_path TO "tenant_acme"', []], ['RESET search_path', []]], $this->statements);
    }

    /**
     * Session level (false): a transaction-local value set outside a
     * transaction is gone before the next statement, as the 4.1.0 draft's
     * set_config(…, true) was.
     */
    #[Test]
    public function rowLevelSecuritySetsTheParameterForTheSessionAndEmptiesIt(): void
    {
        $hook = $this->hook(new DatabaseScope(DatabaseIsolationStrategy::RlsParameter, 'my_app.tenant'));

        $hook->onTenantActivated(Tenants::acme());
        $hook->onTenantDeactivated(Tenants::acme());

        self::assertSame(
            [['SELECT set_config(?, ?, false)', ['my_app.tenant', Tenants::ACME]], ["SELECT set_config(?, '', false)", ['my_app.tenant']]],
            $this->statements,
        );
    }

    #[Test]
    public function queryConditionsLeaveTheConnectionAlone(): void
    {
        $hook = $this->hook(new DatabaseScope(DatabaseIsolationStrategy::QueryCondition));

        $hook->onTenantActivated(Tenants::acme());
        $hook->onTenantDeactivated(Tenants::acme());

        self::assertSame([], $this->statements);
    }

    #[Test]
    public function eachTransitionIsLoggedAtDebugLevel(): void
    {
        $hook = $this->hook(new DatabaseScope());

        $hook->onTenantActivated(Tenants::acme());
        $hook->onTenantDeactivated(Tenants::acme());

        self::assertSame(['Database session confined to the tenant', 'Database session released by the tenant'], $this->logger->messages(LogLevel::DEBUG));
        self::assertSame(['strategy' => 'schema_search_path', 'tenant_id' => Tenants::ACME], $this->logger->entries[0]['context']);
        self::assertSame(['strategy' => 'schema_search_path', 'tenant_id' => Tenants::ACME], $this->logger->entries[1]['context']);
    }

    /** With no transaction open, tenant A is off the session before tenant B is set. */
    #[Test]
    #[Group('fail-closed')]
    public function throughTheRegistryEveryTenantIsReleasedBeforeTheNextIsSet(): void
    {
        $registry = new TenantRegistry(hooks: [$this->hook(new DatabaseScope())]);

        $registry->set(Tenants::acme());
        $registry->set(Tenants::globex());
        $registry->clear();

        self::assertSame(
            [['SET search_path TO "tenant_acme"', []], ['RESET search_path', []], ['SET search_path TO "tenant_globex"', []], ['RESET search_path', []]],
            $this->statements,
        );
    }

    private function hook(DatabaseScope $scope): DatabaseConnectionHook
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('executeStatement')->willReturnCallback(function (string $sql, array $params = []): int {
            $this->statements[] = [$sql, array_values($params)];

            return 0;
        });
        $connection->method('executeQuery')->willReturnCallback(function (string $sql, array $params = []): Result {
            $this->statements[] = [$sql, array_values($params)];

            return self::createStub(Result::class);
        });

        return new DatabaseConnectionHook($connection, $scope, $this->logger);
    }
}
