<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Integration;

use KaririCode\Configurator\ConfigurationBuilder;
use KaririCode\Database\Contract\Connection;
use KaririCode\Tenancy\Configuration\TenancyConfiguration;
use KaririCode\Tenancy\Core\Scope\DatabaseIsolationStrategy;
use KaririCode\Tenancy\Enum\ResolutionStrategy;
use KaririCode\Tenancy\Exception\ConfigurationException;
use KaririCode\Tenancy\Integration\DatabaseConnectionHook;
use KaririCode\Tenancy\Provider\TenancyServiceProvider;
use KaririCode\Tenancy\Tests\Support\MemoryContainer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Pilot of the kariricode/configurator entry without a ConfigProvider: the
 * application passes its "tenancy" section to TenancyConfiguration::fromConfig(),
 * whose constructor holds the only defaults.
 */
final class ConfiguratorPilotTest extends TestCase
{
    #[Test]
    public function withoutASectionTheConstructorDefaultsApply(): void
    {
        self::assertEquals(new TenancyConfiguration(), TenancyConfiguration::fromConfig(self::section(null)));
    }

    #[Test]
    public function overridesReachTheConfigurationAndKeepTheOtherDefaults(): void
    {
        $configuration = TenancyConfiguration::fromConfig(self::section(['strategy' => 'rls_parameter', 'resolvers' => ['header'], 'header' => 'X-Org-ID']));

        self::assertSame(DatabaseIsolationStrategy::RlsParameter, $configuration->strategy);
        self::assertSame([ResolutionStrategy::Header], $configuration->resolvers);
        self::assertSame('X-Org-ID', $configuration->header);
        self::assertSame(new TenancyConfiguration()->jwtClaim, $configuration->jwtClaim);
    }

    #[Test]
    public function invalidValuesAreRefused(): void
    {
        foreach ([['strategi' => 'rls_parameter'], ['path_segment' => 'two'], ['resolvers' => ['cookie']]] as $section) {
            try {
                TenancyConfiguration::fromConfig(self::section($section));
                self::fail('An invalid tenancy section was accepted: ' . (string) array_key_first($section));
            } catch (ConfigurationException $refused) {
                self::assertNotSame('', $refused->getMessage());
            }
        }
    }

    #[Test]
    public function registerAndBootOpenNoDatabaseConnection(): void
    {
        $connections = new class {
            private int $opened = 0;

            public function open(): void
            {
                ++$this->opened;
            }

            public function opened(): int
            {
                return $this->opened;
            }
        };
        $connection = self::createStub(Connection::class);
        $container = new MemoryContainer();
        $container->bind(abstract: Connection::class, concrete: static function () use ($connections, $connection): Connection {
            $connections->open();

            return $connection;
        });
        $provider = new TenancyServiceProvider(TenancyConfiguration::fromConfig(self::section(['strategy' => 'rls_parameter'])));

        $provider->register($container);
        $provider->boot();

        self::assertSame(0, $connections->opened());
        self::assertInstanceOf(DatabaseConnectionHook::class, $container->get(DatabaseConnectionHook::class));
        self::assertSame(1, $connections->opened());
    }

    /**
     * @param array<string, mixed>|null $tenancy
     *
     * @return array<array-key, mixed>
     */
    private static function section(?array $tenancy): array
    {
        $section = ConfigurationBuilder::create()->withOverrides($tenancy === null ? [] : ['tenancy' => $tenancy])->build()->get('tenancy', []);
        self::assertIsArray($section);

        return $section;
    }
}
