<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Unit\Core\Resolver;

use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Tenancy\Core\Resolver\ChainTenantResolver;
use KaririCode\Tenancy\Core\Resolver\HeaderTenantResolver;
use KaririCode\Tenancy\Core\Resolver\PathPrefixTenantResolver;
use KaririCode\Tenancy\Core\Resolver\SubdomainTenantResolver;
use KaririCode\Tenancy\Enum\ResolutionStrategy;
use KaririCode\Tenancy\Exception\ConfigurationException;
use KaririCode\Tenancy\Exception\TenancyCode;
use KaririCode\Tenancy\Tests\Support\RecordingLogger;
use KaririCode\Tenancy\Tests\Support\Tenants;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

final class ChainTenantResolverTest extends TestCase
{
    #[Test]
    public function theFirstResolverThatFindsATenantWins(): void
    {
        $chain = new ChainTenantResolver([new HeaderTenantResolver(), new SubdomainTenantResolver()]);
        $request = new ServerRequest('GET', 'https://globex.example.com/', ['X-Tenant-ID' => Tenants::ACME]);

        $result = $chain->resolve($request);

        self::assertSame(Tenants::ACME, $result->rawTenantId);
        self::assertSame(ResolutionStrategy::Header, $result->strategy);
    }

    #[Test]
    public function laterResolversAnswerWhenEarlierOnesFindNothing(): void
    {
        $chain = new ChainTenantResolver([new HeaderTenantResolver(), new SubdomainTenantResolver()]);

        $result = $chain->resolve(new ServerRequest('GET', 'https://globex.example.com/'));

        self::assertSame('globex', $result->rawTenantId);
        self::assertSame(ResolutionStrategy::Subdomain, $result->strategy);
    }

    #[Test]
    public function whenNoneFindsATenantEveryReasonIsKeptWithTheLastStrategy(): void
    {
        $chain = new ChainTenantResolver([new HeaderTenantResolver(), new SubdomainTenantResolver(), new PathPrefixTenantResolver()]);

        $result = $chain->resolve(new ServerRequest('GET', 'https://example.com/orgs/acme'));

        self::assertFalse($result->resolved);
        self::assertSame(ResolutionStrategy::PathPrefix, $result->strategy);
        self::assertSame(
            '[header(X-Tenant-ID)] header X-Tenant-ID absent | [subdomain] host has no label before the 2 of the base domain | [path[2]] no segment tenants at index 1',
            $result->trace,
        );
    }

    #[Test]
    public function theLastStrategyIsTheOneReportedForASingleResolver(): void
    {
        $result = (new ChainTenantResolver([new SubdomainTenantResolver()]))->resolve(new ServerRequest('GET', 'https://example.com/'));

        self::assertSame(ResolutionStrategy::Subdomain, $result->strategy);
    }

    #[Test]
    public function eachOutcomeIsLoggedAtDebugLevelWithoutRequestValues(): void
    {
        $logger = new RecordingLogger();
        $chain = new ChainTenantResolver([new HeaderTenantResolver()], $logger);

        $chain->resolve(new ServerRequest('GET', '/', ['X-Tenant-ID' => 'secret-value']));
        $chain->resolve(new ServerRequest('GET', '/'));

        self::assertSame(['A resolver identified the tenant', 'No resolver identified the tenant'], $logger->messages(LogLevel::DEBUG));
        self::assertSame(['resolver' => 'header(X-Tenant-ID)', 'trace' => 'header X-Tenant-ID'], $logger->entries[0]['context']);
        self::assertSame(['trace' => '[header(X-Tenant-ID)] header X-Tenant-ID absent'], $logger->entries[1]['context']);
    }

    #[Test]
    public function theNameListsTheChain(): void
    {
        $chain = new ChainTenantResolver([new HeaderTenantResolver(), new SubdomainTenantResolver()]);

        self::assertSame('chain(header(X-Tenant-ID), subdomain)', $chain->name());
    }

    #[Test]
    public function anEmptyChainIsRefused(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(TenancyCode::InvalidOption->value);
        $this->expectExceptionMessage('[TN_9240] The tenancy option "resolvers" must name at least one resolver.');

        new ChainTenantResolver([]);
    }
}
