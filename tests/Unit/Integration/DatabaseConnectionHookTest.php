<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Unit\Integration;

use KaririCode\Database\Contract\Connection;
use KaririCode\Database\Contract\Result;
use KaririCode\Tenancy\Integration\DatabaseConnectionHook;
use KaririCode\Tenancy\Core\Registry\TenantRegistry;
use KaririCode\Tenancy\Core\Scope\DatabaseIsolationStrategy;
use KaririCode\Tenancy\Core\Scope\DatabaseScope;
use KaririCode\Tenancy\Exception\TenancyCode;
use KaririCode\Tenancy\Exception\TenantHeldByTransactionException;
use KaririCode\Tenancy\Exception\TenantLifecycleException;
use KaririCode\Tenancy\Tests\Support\RecordingLogger;
use KaririCode\Tenancy\Tests\Support\Tenants;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

final class DatabaseConnectionHookTest extends TestCase
{
    /** @var list<array{string, list<mixed>}> */
    private array $statements = [];

    private RecordingLogger $logger;

    /** The nesting level of the session, and what its transaction-local parameter holds. */
    private int $level = 0;

    private ?string $marked = null;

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

    // ── Open transactions ────────────────────────────────────────────────

    /**
     * What ends with the transaction of the activation cannot bring the tenant
     * back: a rollback restores a session without one.
     */
    #[Test]
    #[DataProvider('strategiesOfTheSession')]
    public function workInsideATransactionThatWasOpenWithoutATenantIsAllowed(DatabaseScope $scope): void
    {
        $registry = new TenantRegistry(hooks: [$this->hook($scope)]);

        foreach ([1, 2] as $level) {
            $this->level = $level;
            self::assertSame('done', $registry->run(Tenants::acme(), static fn(): string => 'done'));
        }

        self::assertFalse($registry->hasContext());
    }

    /** @return iterable<string, array{DatabaseScope}> */
    public static function strategiesOfTheSession(): iterable
    {
        yield 'schema' => [new DatabaseScope()];
        yield 'row-level security' => [new DatabaseScope(DatabaseIsolationStrategy::RlsParameter, 'my_app.tenant')];
    }

    /** @return iterable<string, array{DatabaseScope, int, int, bool}> scope, level at the activation and at the release, and whether the first transaction ended */
    public static function transactionsThatCanBringTheTenantBack(): iterable
    {
        foreach (self::strategiesOfTheSession() as $name => [$scope]) {
            yield "{$name}: opened after the activation" => [$scope, 0, 1, false];
            yield "{$name}: a savepoint after the activation" => [$scope, 1, 2, false];
            yield "{$name}: another transaction of the same level" => [$scope, 1, 1, true];
        }
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('transactionsThatCanBringTheTenantBack')]
    public function aReleaseThatARollbackCanUndoResetsTheSessionAndAsksForANewWorker(DatabaseScope $scope, int $activated, int $released, bool $ended): void
    {
        $registry = new TenantRegistry(hooks: [$this->hook($scope)]);
        $this->level = $activated;
        $registry->set(Tenants::acme());
        $this->marked = $ended ? null : $this->marked;
        $this->level = $released;
        $this->statements = [];

        try {
            $registry->clear();
            self::fail('the release was accepted');
        } catch (TenantLifecycleException $refused) {
            self::assertSame(TenancyCode::HookDeactivationFailed, $refused->errorCode);
            $cause = $refused->failures[0];
            self::assertInstanceOf(TenantHeldByTransactionException::class, $cause);
            self::assertSame(Tenants::ACME, $cause->tenantId->value);
        }

        self::assertCount(1, $this->statements, 'the session is reset all the same');
        self::assertFalse($registry->hasContext());
    }

    #[Test]
    #[Group('fail-closed')]
    public function theNextTenantIsNotBoundWhileARollbackCanBringTheOneBeforeBack(): void
    {
        $registry = new TenantRegistry(hooks: [$this->hook(new DatabaseScope())]);
        $registry->set(Tenants::acme());
        $this->level = 1;

        try {
            $registry->run(Tenants::globex(), static fn() => self::fail('the work ran'));
        } catch (TenantLifecycleException $refused) {
            self::assertSame(TenancyCode::HookDeactivationFailed, $refused->errorCode);
        }

        self::assertFalse($registry->hasContext());
        self::assertNotContains(['SET search_path TO "tenant_globex"', []], $this->statements);
    }

    #[Test]
    public function queryConditionsDoNotAskForTheTransaction(): void
    {
        $this->level = 1;
        $registry = new TenantRegistry(hooks: [$this->hook(new DatabaseScope(DatabaseIsolationStrategy::QueryCondition))]);

        $registry->set(Tenants::acme());
        $registry->clear();

        self::assertSame([], $this->statements);
        self::assertNull($this->marked);
    }

    private function hook(DatabaseScope $scope): DatabaseConnectionHook
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('transactionNestingLevel')->willReturnCallback(fn(): int => $this->level);
        $connection->method('executeStatement')->willReturnCallback(function (string $sql, array $params = []): int {
            $this->statements[] = [$sql, array_values($params)];

            return 0;
        });
        $connection->method('executeQuery')->willReturnCallback(function (string $sql, array $params = []): Result {
            $result = self::createStub(Result::class);

            if ($sql === 'SELECT set_config(?, ?, true)') {
                self::assertSame('kariricode_tenancy.activation_level', $params[0]);
                self::assertIsString($params[1]);
                $this->marked = $params[1];
            } elseif ($sql === 'SELECT current_setting(?, true)') {
                self::assertSame(['kariricode_tenancy.activation_level'], $params);
                $result->method('fetchOne')->willReturn($this->marked);
            } else {
                $this->statements[] = [$sql, array_values($params)];
            }

            return $result;
        });

        return new DatabaseConnectionHook($connection, $scope, $this->logger);
    }
}
