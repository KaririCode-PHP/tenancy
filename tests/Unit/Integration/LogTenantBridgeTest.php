<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Unit\Integration;

use KaririCode\Tenancy\Integration\LogTenantBridge;
use KaririCode\Tenancy\Core\Registry\TenantRegistry;
use KaririCode\Tenancy\Core\Scope\LogScope;
use KaririCode\Tenancy\Tests\Support\RecordingLogger;
use KaririCode\Tenancy\Tests\Support\Tenants;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

final class LogTenantBridgeTest extends TestCase
{
    private RecordingLogger $inner;

    private TenantRegistry $registry;

    private LogTenantBridge $logger;

    protected function setUp(): void
    {
        $this->inner = new RecordingLogger();
        $this->registry = new TenantRegistry();
        $this->logger = new LogTenantBridge($this->inner, new LogScope(), $this->registry);
    }

    #[Test]
    public function entriesCarryTheTenantWhileOneIsBound(): void
    {
        $this->registry->set(Tenants::acme());

        $this->logger->info('Invoice issued', ['invoice' => 42]);

        self::assertSame(
            [['level' => LogLevel::INFO, 'message' => 'Invoice issued', 'context' => ['invoice' => 42, 'tenant_id' => Tenants::ACME, 'tenant_name' => 'Acme']]],
            $this->inner->entries,
        );
    }

    #[Test]
    public function entriesPassUnchangedWithoutATenant(): void
    {
        $this->logger->log(LogLevel::NOTICE, 'Boot', ['phase' => 'register']);

        self::assertSame([['level' => LogLevel::NOTICE, 'message' => 'Boot', 'context' => ['phase' => 'register']]], $this->inner->entries);
    }

    #[Test]
    public function entriesAfterTheTenantIsReleasedAreNotTagged(): void
    {
        $this->registry->set(Tenants::acme());
        $this->registry->clear();

        $this->logger->warning('Landlord task');

        self::assertSame([], $this->inner->entries[0]['context']);
    }

    #[Test]
    public function aKeyTheApplicationSetWins(): void
    {
        $this->registry->set(Tenants::acme());

        $this->logger->error('Cross-tenant audit', ['tenant_id' => Tenants::GLOBEX]);

        self::assertSame(Tenants::GLOBEX, $this->inner->entries[0]['context']['tenant_id']);
    }
}
