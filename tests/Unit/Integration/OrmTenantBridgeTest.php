<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Unit\Integration;

use KaririCode\Tenancy\Integration\OrmTenantBridge;
use KaririCode\Tenancy\Core\Registry\TenantRegistry;
use KaririCode\Tenancy\Core\Scope\DatabaseIsolationStrategy;
use KaririCode\Tenancy\Core\Scope\DatabaseScope;
use KaririCode\Tenancy\Tests\Support\RecordingLogger;
use KaririCode\Tenancy\Tests\Support\Tenants;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

final class OrmTenantBridgeTest extends TestCase
{
    private TenantRegistry $registry;

    private RecordingLogger $logger;

    protected function setUp(): void
    {
        $this->registry = new TenantRegistry();
        $this->logger = new RecordingLogger();
    }

    #[Test]
    public function schemaIsolationGivesTheSearchPathStatement(): void
    {
        $this->registry->set(Tenants::acme());

        self::assertSame('SET LOCAL search_path TO "tenant_acme"', $this->bridge(DatabaseIsolationStrategy::SchemaSearchPath)->isolationStatement());
        self::assertSame(['Tenant isolation statement'], $this->logger->messages(LogLevel::DEBUG));
        self::assertSame(['sql' => 'SET LOCAL search_path TO "tenant_acme"', 'strategy' => 'schema_search_path', 'tenant_id' => Tenants::ACME], $this->logger->entries[0]['context']);
    }

    #[Test]
    public function rowLevelSecurityGivesTheParameterStatement(): void
    {
        $this->registry->set(Tenants::acme());

        self::assertSame("SET LOCAL app.tenant_id = '" . Tenants::ACME . "'", $this->bridge(DatabaseIsolationStrategy::RlsParameter)->isolationStatement());
    }

    #[Test]
    public function queryConditionsGiveTheTenantIdAndNoStatement(): void
    {
        $this->registry->set(Tenants::acme());
        $bridge = $this->bridge(DatabaseIsolationStrategy::QueryCondition);

        self::assertNull($bridge->isolationStatement());
        self::assertSame(Tenants::ACME, $bridge->tenantIdForQuery());
        self::assertSame([], $this->logger->entries);
    }

    #[Test]
    public function connectionStrategiesGiveNoTenantIdForQueries(): void
    {
        $this->registry->set(Tenants::acme());

        self::assertNull($this->bridge(DatabaseIsolationStrategy::SchemaSearchPath)->tenantIdForQuery());
        self::assertNull($this->bridge(DatabaseIsolationStrategy::RlsParameter)->tenantIdForQuery());
    }

    /** Landlord queries never get the previous tenant's schema. */
    #[Test]
    #[Group('fail-closed')]
    public function withoutATenantThereIsNothingToApply(): void
    {
        $this->registry->set(Tenants::acme());
        $this->registry->clear();

        foreach (DatabaseIsolationStrategy::cases() as $strategy) {
            self::assertNull($this->bridge($strategy)->isolationStatement(), $strategy->value);
            self::assertNull($this->bridge($strategy)->tenantIdForQuery(), $strategy->value);
        }

        self::assertSame([], $this->logger->entries);
    }

    private function bridge(DatabaseIsolationStrategy $strategy): OrmTenantBridge
    {
        return new OrmTenantBridge(new DatabaseScope($strategy), $this->registry, $this->logger);
    }
}
