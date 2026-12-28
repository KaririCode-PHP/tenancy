<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Unit\Core\Resolver;

use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Tenancy\Core\Resolver\HeaderTenantResolver;
use KaririCode\Tenancy\Enum\ResolutionStrategy;
use KaririCode\Tenancy\Exception\ConfigurationException;
use KaririCode\Tenancy\Exception\TenancyCode;
use KaririCode\Tenancy\Tests\Support\Tenants;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;

final class HeaderTenantResolverTest extends TestCase
{
    #[Test]
    public function theDefaultHeaderCarriesTheTenant(): void
    {
        $result = (new HeaderTenantResolver())->resolve(new ServerRequest('GET', '/', ['X-Tenant-ID' => '  ' . Tenants::ACME . ' ']));

        self::assertTrue($result->resolved);
        self::assertSame(Tenants::ACME, $result->rawTenantId);
        self::assertSame(ResolutionStrategy::Header, $result->strategy);
        self::assertSame('header X-Tenant-ID', $result->trace);
    }

    /** PSR-7 does not require getHeader() to drop the space RFC 9110 puts around a value. */
    #[Test]
    public function spaceAroundTheValueIsDropped(): void
    {
        $request = self::createStub(ServerRequestInterface::class);
        $request->method('getHeader')->willReturn(["\t" . Tenants::ACME . '  ']);

        self::assertSame(Tenants::ACME, (new HeaderTenantResolver())->resolve($request)->rawTenantId);
    }

    #[Test]
    public function headerNamesAreCaseInsensitive(): void
    {
        $result = (new HeaderTenantResolver('X-Workspace'))->resolve(new ServerRequest('GET', '/', ['x-workspace' => Tenants::ACME]));

        self::assertSame(Tenants::ACME, $result->rawTenantId);
    }

    #[Test]
    public function anAbsentHeaderIsNotResolved(): void
    {
        $result = (new HeaderTenantResolver())->resolve(new ServerRequest('GET', '/'));

        self::assertFalse($result->resolved);
        self::assertNull($result->rawTenantId);
        self::assertSame(ResolutionStrategy::Header, $result->strategy);
        self::assertSame('header X-Tenant-ID absent', $result->trace);
    }

    #[Test]
    public function anEmptyHeaderIsNotResolved(): void
    {
        $result = (new HeaderTenantResolver())->resolve(new ServerRequest('GET', '/', ['X-Tenant-ID' => '   ']));

        self::assertFalse($result->resolved);
        self::assertSame('header X-Tenant-ID empty', $result->trace);
    }

    /** A proxy may append its own value after the client's: neither wins. */
    #[Test]
    #[Group('fail-closed')]
    public function aHeaderSentTwiceIsAmbiguousAndNotResolved(): void
    {
        $request = (new ServerRequest('GET', '/'))
            ->withHeader('X-Tenant-ID', Tenants::GLOBEX)
            ->withAddedHeader('X-Tenant-ID', Tenants::ACME);

        $result = (new HeaderTenantResolver())->resolve($request);

        self::assertFalse($result->resolved);
        self::assertSame('header X-Tenant-ID sent more than once', $result->trace);
    }

    #[Test]
    public function tracesNeverRepeatTheValue(): void
    {
        $resolver = new HeaderTenantResolver();
        $twice = (new ServerRequest('GET', '/'))->withHeader('X-Tenant-ID', 'secret-1')->withAddedHeader('X-Tenant-ID', 'secret-2');

        self::assertStringNotContainsString('secret', $resolver->resolve($twice)->trace);
        self::assertStringNotContainsString('secret', $resolver->resolve(new ServerRequest('GET', '/', ['X-Tenant-ID' => 'secret-3']))->trace);
    }

    #[Test]
    public function theNameShowsTheHeader(): void
    {
        self::assertSame('header(X-Workspace)', (new HeaderTenantResolver('X-Workspace'))->name());
    }

    #[Test]
    public function anEmptyHeaderNameIsRefused(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(TenancyCode::InvalidOption->value);
        $this->expectExceptionMessage('[TN_9240] The tenancy option "header" must not be empty.');

        new HeaderTenantResolver(' ');
    }
}
