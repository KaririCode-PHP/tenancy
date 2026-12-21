<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Unit\Core\Resolver;

use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Tenancy\Core\Resolver\PathPrefixTenantResolver;
use KaririCode\Tenancy\Enum\ResolutionStrategy;
use KaririCode\Tenancy\Exception\ConfigurationException;
use KaririCode\Tenancy\Exception\TenancyCode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PathPrefixTenantResolverTest extends TestCase
{
    #[Test]
    public function theSegmentAfterTenantsCarriesTheTenant(): void
    {
        $result = (new PathPrefixTenantResolver())->resolve(new ServerRequest('GET', '/tenants/acme/invoices'));

        self::assertTrue($result->resolved);
        self::assertSame('acme', $result->rawTenantId);
        self::assertSame(ResolutionStrategy::PathPrefix, $result->strategy);
        self::assertSame('path segment 2', $result->trace);
    }

    #[Test]
    public function theSegmentIsTakenAsItAppearsInThePath(): void
    {
        self::assertSame('acme%20corp', (new PathPrefixTenantResolver())->resolve(new ServerRequest('GET', '/tenants/acme%20corp'))->rawTenantId);
    }

    #[Test]
    public function aPathWithoutThePrefixIsNotResolved(): void
    {
        $resolver = new PathPrefixTenantResolver();

        foreach (['/orgs/acme', '/', '', '/Tenants/acme'] as $path) {
            $result = $resolver->resolve(new ServerRequest('GET', $path));

            self::assertFalse($result->resolved, $path);
            self::assertSame('no segment tenants at index 1', $result->trace, $path);
        }
    }

    #[Test]
    public function aPrefixWithoutATenantSegmentIsNotResolved(): void
    {
        $resolver = new PathPrefixTenantResolver();

        foreach (['/tenants', '/tenants/', '/tenants//invoices'] as $path) {
            $result = $resolver->resolve(new ServerRequest('GET', $path));

            self::assertFalse($result->resolved, $path);
            self::assertSame('no segment at index 2', $result->trace, $path);
        }
    }

    #[Test]
    public function anotherPrefixAndIndexCanBeUsed(): void
    {
        $resolver = new PathPrefixTenantResolver(3, 'orgs');

        self::assertSame('acme', $resolver->resolve(new ServerRequest('GET', '/api/orgs/acme/reports'))->rawTenantId);
        self::assertFalse($resolver->resolve(new ServerRequest('GET', '/api/teams/acme/reports'))->resolved);
        self::assertSame('path[3]', $resolver->name());
    }

    #[Test]
    public function withoutAPrefixTheSegmentAtTheIndexIsTaken(): void
    {
        $resolver = new PathPrefixTenantResolver(1, null);

        self::assertSame('acme', $resolver->resolve(new ServerRequest('GET', '/acme/invoices'))->rawTenantId);
        self::assertFalse($resolver->resolve(new ServerRequest('GET', '/'))->resolved);
    }

    #[Test]
    public function tracesNeverRepeatThePath(): void
    {
        $resolver = new PathPrefixTenantResolver();

        self::assertStringNotContainsString('secret', $resolver->resolve(new ServerRequest('GET', '/secret/acme'))->trace);
        self::assertStringNotContainsString('secret', $resolver->resolve(new ServerRequest('GET', '/tenants/secret'))->trace);
    }

    /** @return iterable<string, array{int, string|null, string, string}> */
    public static function settingsOutOfRange(): iterable
    {
        yield 'index 0' => [0, null, 'path_segment', 'must be 1 or more'];
        yield 'negative index' => [-1, 'tenants', 'path_segment', 'must be 1 or more'];
        yield 'index 1 with a prefix' => [1, 'tenants', 'path_segment', 'must be 2 or more when a path prefix is required'];
        yield 'empty prefix' => [2, '', 'path_prefix', 'must not be empty; null disables the prefix check'];
    }

    #[Test]
    #[DataProvider('settingsOutOfRange')]
    public function settingsOutOfRangeAreRefused(int $index, ?string $prefix, string $option, string $constraint): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(TenancyCode::InvalidOption->value);
        $this->expectExceptionMessage("[TN_9240] The tenancy option \"{$option}\" {$constraint}.");

        new PathPrefixTenantResolver($index, $prefix);
    }

    #[Test]
    public function theSmallestIndexEachSettingAllowsIsAccepted(): void
    {
        self::assertSame('path[1]', (new PathPrefixTenantResolver(1, null))->name());
        self::assertSame('path[2]', (new PathPrefixTenantResolver(2, 'tenants'))->name());
    }
}
