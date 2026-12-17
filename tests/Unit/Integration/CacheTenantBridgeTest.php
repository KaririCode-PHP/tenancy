<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Unit\Integration;

use KaririCode\Tenancy\Integration\CacheTenantBridge;
use KaririCode\Tenancy\Exception\InvalidCacheKeyException;
use KaririCode\Tenancy\Exception\TenancyCode;
use KaririCode\Tenancy\Core\Registry\TenantRegistry;
use KaririCode\Tenancy\Core\Scope\CacheScope;
use KaririCode\Tenancy\Tests\Support\MemoryCache;
use KaririCode\Tenancy\Tests\Support\RecordingLogger;
use KaririCode\Tenancy\Tests\Support\Tenants;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use Psr\SimpleCache\InvalidArgumentException;

final class CacheTenantBridgeTest extends TestCase
{
    private const string ACME = 't_' . Tenants::ACME . '.';

    private const string GLOBEX = 't_' . Tenants::GLOBEX . '.';

    private MemoryCache $inner;

    private TenantRegistry $registry;

    private RecordingLogger $logger;

    private CacheTenantBridge $cache;

    protected function setUp(): void
    {
        $this->inner = new MemoryCache();
        $this->registry = new TenantRegistry();
        $this->logger = new RecordingLogger();
        $this->cache = new CacheTenantBridge($this->inner, new CacheScope(), $this->registry, $this->logger);
    }

    #[Test]
    public function keysLandInTheTenantsKeyspace(): void
    {
        $this->registry->set(Tenants::acme());

        self::assertTrue($this->cache->set('plan', 'enterprise', 60));

        self::assertSame([self::ACME . 'plan' => 'enterprise'], $this->inner->entries);
        self::assertSame('enterprise', $this->cache->get('plan'));
        self::assertTrue($this->cache->has('plan'));
        self::assertTrue($this->cache->delete('plan'));
        self::assertSame([], $this->inner->entries);
        self::assertSame('free', $this->cache->get('plan', 'free'));
        self::assertFalse($this->cache->has('plan'));
    }

    #[Test]
    public function withoutATenantKeysPassUnchanged(): void
    {
        $this->cache->set('settings', 'global');

        self::assertSame(['settings' => 'global'], $this->inner->entries);
        self::assertSame('global', $this->cache->get('settings'));
    }

    #[Test]
    public function tenantsCannotReadEachOthersEntries(): void
    {
        $this->registry->set(Tenants::acme());
        $this->cache->set('plan', 'enterprise');
        $this->registry->set(Tenants::globex());

        self::assertNull($this->cache->get('plan'));
        self::assertFalse($this->cache->has('plan'));
    }

    /** The bridge keeps no copy of the tenant, so releasing it releases the cache too. */
    #[Test]
    #[Group('fail-closed')]
    public function releasingTheTenantReleasesTheCache(): void
    {
        $this->registry->set(Tenants::acme());
        $this->cache->set('plan', 'enterprise');
        $this->registry->clear();

        self::assertNull($this->cache->get('plan'));
        $this->cache->set('plan', 'landlord');
        self::assertSame([self::ACME . 'plan' => 'enterprise', 'plan' => 'landlord'], $this->inner->entries);
    }

    #[Test]
    public function getMultipleAnswersEveryKeyUnderTheCallersKey(): void
    {
        $this->registry->set(Tenants::acme());
        $this->inner->entries = [self::ACME . 'a' => 1, self::ACME . 'b' => null, self::GLOBEX . 'c' => 3];

        self::assertSame(['a' => 1, 'b' => null, 'c' => 'none'], $this->cache->getMultiple(['a', 'b', 'c'], 'none'));
    }

    #[Test]
    public function getMultipleAcceptsAnyIterableAndRepeatedKeys(): void
    {
        $this->registry->set(Tenants::acme());
        $this->inner->entries = [self::ACME . 'a' => 1];

        self::assertSame(['a' => 1], $this->cache->getMultiple((static function (): \Generator {
            yield 'a';
            yield 'a';
        })()));
    }

    #[Test]
    public function getMultipleWorksWithAnInnerCacheThatReturnsAnArray(): void
    {
        $inner = $this->createMock(\Psr\SimpleCache\CacheInterface::class);
        $inner->expects(self::once())->method('getMultiple')->with([self::ACME . 'a', self::ACME . 'b'], 0)->willReturn([self::ACME . 'a' => 1]);
        $this->registry->set(Tenants::acme());

        self::assertSame(['a' => 1, 'b' => 0], (new CacheTenantBridge($inner, new CacheScope(), $this->registry))->getMultiple(['a', 'b'], 0));
    }

    #[Test]
    public function setMultipleAndDeleteMultiplePrefixEveryKey(): void
    {
        $this->registry->set(Tenants::acme());

        self::assertTrue($this->cache->setMultiple(['a' => 1, 7 => 'seven']));
        self::assertSame([self::ACME . 'a' => 1, self::ACME . '7' => 'seven'], $this->inner->entries);
        self::assertTrue($this->cache->deleteMultiple(['a', '7']));
        self::assertSame([], $this->inner->entries);
    }

    #[Test]
    #[Group('fail-closed')]
    public function anIllegalKeyThrowsThePsr16ExceptionAndWritesNothing(): void
    {
        $this->registry->set(Tenants::acme());
        $values = (static function (): \Generator {
            yield 'a' => 1;
            yield 1.5 => 2;
        })();

        try {
            $this->cache->setMultiple($values);
            self::fail('no exception');
        } catch (InvalidArgumentException $error) {
            self::assertInstanceOf(InvalidCacheKeyException::class, $error);
            self::assertSame(TenancyCode::IllegalCacheKey, $error->errorCode);
            self::assertStringContainsString('float given', $error->getMessage());
        }

        self::assertSame([], $this->inner->entries);
    }

    /** PSR-16 cannot flush one tenant: clear() would evict them all (ADR-006). */
    #[Test]
    #[Group('fail-closed')]
    public function clearIsRefusedInTenantScope(): void
    {
        $this->inner->entries = [self::GLOBEX . 'plan' => 'free'];
        $this->registry->set(Tenants::acme());

        self::assertFalse($this->cache->clear());

        self::assertFalse($this->inner->cleared);
        self::assertSame([self::GLOBEX . 'plan' => 'free'], $this->inner->entries);
        self::assertSame(['Cache clear() refused in tenant scope: it would evict every tenant'], $this->logger->messages(LogLevel::WARNING));
        self::assertSame(['tenant_id' => Tenants::ACME], $this->logger->entries[0]['context']);
    }

    #[Test]
    public function clearFlushesTheStoreWithoutATenant(): void
    {
        $this->inner->entries = [self::GLOBEX . 'plan' => 'free'];

        self::assertTrue($this->cache->clear());

        self::assertTrue($this->inner->cleared);
        self::assertSame([], $this->logger->entries);
    }
}
