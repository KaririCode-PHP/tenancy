<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Unit\Configuration;

use KaririCode\Tenancy\Configuration\TenancyConfiguration;
use KaririCode\Tenancy\Enum\ResolutionStrategy;
use KaririCode\Tenancy\Exception\ConfigurationException;
use KaririCode\Tenancy\Exception\TenancyCode;
use KaririCode\Tenancy\Core\Scope\DatabaseIsolationStrategy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TenancyConfigurationTest extends TestCase
{
    #[Test]
    public function theDefaultsAreTheDocumentedOnes(): void
    {
        $configuration = new TenancyConfiguration();

        self::assertSame(DatabaseIsolationStrategy::SchemaSearchPath, $configuration->strategy);
        self::assertSame('app.tenant_id', $configuration->rlsParameter);
        self::assertSame([ResolutionStrategy::JwtClaim, ResolutionStrategy::Header], $configuration->resolvers);
        self::assertSame('X-Tenant-ID', $configuration->header);
        self::assertSame('tenant_id', $configuration->jwtClaim);
        self::assertSame(2, $configuration->subdomainBaseParts);
        self::assertSame(2, $configuration->pathSegment);
        self::assertSame('tenants', $configuration->pathPrefix);
        self::assertSame([], $configuration->hooks);
    }

    #[Test]
    public function anEmptySectionKeepsTheDefaults(): void
    {
        self::assertEquals(new TenancyConfiguration(), TenancyConfiguration::fromConfig([]));
    }

    #[Test]
    public function everyOptionIsRead(): void
    {
        $configuration = TenancyConfiguration::fromConfig([
            'strategy' => 'rls_parameter',
            'rls_parameter' => 'my_app.tenant',
            'resolvers' => ['subdomain', 'path_prefix', 'header', 'jwt_claim'],
            'header' => 'X-Workspace',
            'jwt_claim' => 'org',
            'subdomain_base_parts' => 3,
            'path_segment' => 3,
            'path_prefix' => 'orgs',
            'hooks' => ['db.hook', 'search.hook'],
        ]);

        self::assertSame(DatabaseIsolationStrategy::RlsParameter, $configuration->strategy);
        self::assertSame('my_app.tenant', $configuration->rlsParameter);
        self::assertSame([ResolutionStrategy::Subdomain, ResolutionStrategy::PathPrefix, ResolutionStrategy::Header, ResolutionStrategy::JwtClaim], $configuration->resolvers);
        self::assertSame('X-Workspace', $configuration->header);
        self::assertSame('org', $configuration->jwtClaim);
        self::assertSame(3, $configuration->subdomainBaseParts);
        self::assertSame(3, $configuration->pathSegment);
        self::assertSame('orgs', $configuration->pathPrefix);
        self::assertSame(['db.hook', 'search.hook'], $configuration->hooks);
    }

    #[Test]
    public function aNullPathPrefixDisablesTheCheck(): void
    {
        self::assertNull(TenancyConfiguration::fromConfig(['path_prefix' => null])->pathPrefix);
    }

    /** A misspelled option must not leave the default isolation in place unnoticed (ADR-007). */
    #[Test]
    #[Group('fail-closed')]
    public function anUnknownOptionIsRefused(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(TenancyCode::InvalidOption->value);
        $this->expectExceptionMessage('[TN_9240] The tenancy option "stategy" is not a tenancy option; the options are strategy, rls_parameter, resolvers, header, jwt_claim, subdomain_base_parts, path_segment, path_prefix, hooks.');

        TenancyConfiguration::fromConfig(['stategy' => 'query_condition']);
    }

    #[Test]
    #[Group('fail-closed')]
    public function anIntegerKeyIsAnUnknownOption(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('The tenancy option "0" is not a tenancy option');

        TenancyConfiguration::fromConfig(['schema_search_path']);
    }

    /** @return iterable<string, array{array<mixed>, string}> */
    public static function valuesOfTheWrongType(): iterable
    {
        yield 'unknown strategy' => [['strategy' => 'schema'], 'The tenancy option "strategy" must be one of schema_search_path, rls_parameter, query_condition.'];
        yield 'strategy not a string' => [['strategy' => 1], 'The tenancy option "strategy" must be one of schema_search_path, rls_parameter, query_condition.'];
        yield 'rls_parameter not a string' => [['rls_parameter' => ['app.tenant_id']], 'The tenancy option "rls_parameter" must be a string.'];
        yield 'header not a string' => [['header' => null], 'The tenancy option "header" must be a string.'];
        yield 'jwt_claim not a string' => [['jwt_claim' => 7], 'The tenancy option "jwt_claim" must be a string.'];
        yield 'subdomain_base_parts a string' => [['subdomain_base_parts' => '3'], 'The tenancy option "subdomain_base_parts" must be an integer.'];
        yield 'path_segment a float' => [['path_segment' => 2.0], 'The tenancy option "path_segment" must be an integer.'];
        yield 'path_prefix not a string' => [['path_prefix' => false], 'The tenancy option "path_prefix" must be a string.'];
        yield 'resolvers a string' => [['resolvers' => 'header'], 'The tenancy option "resolvers" must be a list of resolver names: header, subdomain, jwt_claim, path_prefix.'];
        yield 'resolvers with an unknown name' => [['resolvers' => ['header', 'jwt']], 'The tenancy option "resolvers" must be a list of resolver names: header, subdomain, jwt_claim, path_prefix.'];
        yield 'resolvers with a non-string' => [['resolvers' => ['header', 1]], 'The tenancy option "resolvers" must be a list of resolver names: header, subdomain, jwt_claim, path_prefix.'];
        yield 'resolvers keyed' => [['resolvers' => ['first' => 'header']], 'The tenancy option "resolvers" must be a list of resolver names: header, subdomain, jwt_claim, path_prefix.'];
        yield 'hooks a string' => [['hooks' => 'db.hook'], 'The tenancy option "hooks" must be a list of container ids.'];
        yield 'hooks with an empty id' => [['hooks' => ['db.hook', '']], 'The tenancy option "hooks" must be a list of container ids.'];
        yield 'hooks with a non-string' => [['hooks' => [new \stdClass()]], 'The tenancy option "hooks" must be a list of container ids.'];
        yield 'hooks keyed' => [['hooks' => ['db' => 'db.hook']], 'The tenancy option "hooks" must be a list of container ids.'];
    }

    /** @param array<mixed> $section */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('valuesOfTheWrongType')]
    public function aValueOfTheWrongTypeIsRefused(array $section, string $message): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(TenancyCode::InvalidOption->value);
        $this->expectExceptionMessage('[TN_9240] ' . $message);

        TenancyConfiguration::fromConfig($section);
    }

    #[Test]
    public function anEmptyResolverListIsLeftToTheChainToRefuse(): void
    {
        self::assertSame([], TenancyConfiguration::fromConfig(['resolvers' => []])->resolvers);
    }
}
