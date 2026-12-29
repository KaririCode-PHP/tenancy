<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Unit\Core\Resolver;

use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Tenancy\Core\Resolver\SubdomainTenantResolver;
use KaririCode\Tenancy\Enum\ResolutionStrategy;
use KaririCode\Tenancy\Exception\ConfigurationException;
use KaririCode\Tenancy\Exception\TenancyCode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SubdomainTenantResolverTest extends TestCase
{
    #[Test]
    public function theFirstLabelCarriesTheTenant(): void
    {
        $result = (new SubdomainTenantResolver())->resolve(new ServerRequest('GET', 'https://Acme.Example.com:8443/invoices'));

        self::assertTrue($result->resolved);
        self::assertSame('acme', $result->rawTenantId);
        self::assertSame(ResolutionStrategy::Subdomain, $result->strategy);
        self::assertSame('host label 1', $result->trace);
    }

    #[Test]
    public function deeperHostsYieldTheirFirstLabel(): void
    {
        self::assertSame('eu', (new SubdomainTenantResolver())->resolve(new ServerRequest('GET', 'https://eu.acme.example.com/'))->rawTenantId);
    }

    #[Test]
    public function labelsSuchAsWwwAreReturnedForTheMapperToDecide(): void
    {
        self::assertSame('www', (new SubdomainTenantResolver())->resolve(new ServerRequest('GET', 'https://www.example.com/'))->rawTenantId);
    }

    #[Test]
    public function aBaseOfThreeLabelsServesSecondLevelDomains(): void
    {
        $resolver = new SubdomainTenantResolver(3);

        self::assertSame('acme', $resolver->resolve(new ServerRequest('GET', 'https://acme.example.com.br/'))->rawTenantId);
        self::assertFalse($resolver->resolve(new ServerRequest('GET', 'https://example.com.br/'))->resolved);
    }

    /** @return iterable<string, array{string, string}> */
    public static function hostsWithoutATenant(): iterable
    {
        yield 'the base domain' => ['https://example.com/', 'host has no label before the 2 of the base domain'];
        yield 'the base domain, fully qualified' => ['https://example.com./', 'host has no label before the 2 of the base domain'];
        yield 'a single label' => ['http://localhost/', 'host has no label before the 2 of the base domain'];
        yield 'an IPv4 address' => ['http://10.0.0.7/', 'host is an IP address'];
        yield 'an IPv4 address, fully qualified' => ['http://10.0.0.7./', 'host is an IP address'];
        yield 'an IPv6 address' => ['http://[2001:db8::7]:8080/', 'host is an IP address'];
        yield 'an empty first label' => ['https://.example.com/', 'host starts with an empty label'];
        yield 'no host' => ['/invoices', 'no host'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('hostsWithoutATenant')]
    public function aHostWithoutASubdomainIsNotResolved(string $uri, string $reason): void
    {
        $result = (new SubdomainTenantResolver())->resolve(new ServerRequest('GET', $uri));

        self::assertFalse($result->resolved);
        self::assertSame($reason, $result->trace);
    }

    #[Test]
    public function aFullyQualifiedHostYieldsItsFirstLabel(): void
    {
        self::assertSame('acme', (new SubdomainTenantResolver())->resolve(new ServerRequest('GET', 'https://acme.example.com./'))->rawTenantId);
    }

    #[Test]
    public function aBaseOfOneLabelTreatsEveryOtherLabelAsATenant(): void
    {
        $resolver = new SubdomainTenantResolver(1);

        self::assertSame('acme', $resolver->resolve(new ServerRequest('GET', 'http://acme.localhost/'))->rawTenantId);
        self::assertFalse($resolver->resolve(new ServerRequest('GET', 'http://localhost/'))->resolved);
    }

    #[Test]
    public function theNameIsSubdomain(): void
    {
        self::assertSame('subdomain', (new SubdomainTenantResolver())->name());
    }

    #[Test]
    public function aBaseOfNoLabelsIsRefused(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(TenancyCode::InvalidOption->value);
        $this->expectExceptionMessage('[TN_9240] The tenancy option "subdomain_base_parts" must be 1 or more.');

        new SubdomainTenantResolver(0);
    }
}
