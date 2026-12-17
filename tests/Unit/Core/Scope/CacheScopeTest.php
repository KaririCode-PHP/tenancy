<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Unit\Core\Scope;

use KaririCode\Tenancy\Exception\ConfigurationException;
use KaririCode\Tenancy\Exception\TenancyCode;
use KaririCode\Tenancy\Exception\UnsupportedSubjectException;
use KaririCode\Tenancy\Core\Scope\CacheScope;
use KaririCode\Tenancy\Tests\Support\Tenants;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CacheScopeTest extends TestCase
{
    private const string PREFIX = 't_' . Tenants::ACME . '.';

    #[Test]
    public function aKeyGetsTheTenantsPrefixAndADot(): void
    {
        self::assertSame(self::PREFIX . 'user_42', (new CacheScope())->prefix('user_42', Tenants::acme()));
    }

    #[Test]
    public function theDefaultPrefixHasNoCharacterPsr16Reserves(): void
    {
        self::assertDoesNotMatchRegularExpression('#[{}()/\\\\@:]#', (new CacheScope())->prefix('k', Tenants::acme()));
        self::assertSame(39, strlen(self::PREFIX));
    }

    #[Test]
    public function applyPrefixesAStringKey(): void
    {
        self::assertSame(self::PREFIX . 'plan', (new CacheScope())->apply('plan', Tenants::acme()));
    }

    #[Test]
    public function applyRefusesAnythingButAString(): void
    {
        $this->expectException(UnsupportedSubjectException::class);
        $this->expectExceptionCode(TenancyCode::UnsupportedSubject->value);
        $this->expectExceptionMessage(CacheScope::class . ' cannot apply to a subject of type int.');

        (new CacheScope())->apply(42, Tenants::acme());
    }

    #[Test]
    public function stripRemovesTheTenantsPrefix(): void
    {
        self::assertSame('user_42', (new CacheScope())->strip(self::PREFIX . 'user_42', Tenants::acme()));
        self::assertSame('', (new CacheScope())->strip(self::PREFIX, Tenants::acme()));
    }

    #[Test]
    public function stripReturnsNullForAnotherTenantsKey(): void
    {
        $scope = new CacheScope();

        self::assertNull($scope->strip($scope->prefix('user_42', Tenants::globex()), Tenants::acme()));
        self::assertNull($scope->strip('user_42', Tenants::acme()));
    }

    #[Test]
    public function anotherSeparatorCanBeUsed(): void
    {
        $scope = new CacheScope('__');

        self::assertSame('t_' . Tenants::ACME . '__k', $scope->prefix('k', Tenants::acme()));
        self::assertSame('k', $scope->strip('t_' . Tenants::ACME . '__k', Tenants::acme()));
    }

    /** @return iterable<string, array{string}> */
    public static function separatorsThatBreakKeys(): iterable
    {
        yield 'empty' => [''];
        yield 'PSR-16 reserved colon' => [':'];
        yield 'PSR-16 reserved slash' => ['/'];
        yield 'space' => [' '];
        yield 'trailing newline' => [".\n"];
    }

    #[Test]
    #[DataProvider('separatorsThatBreakKeys')]
    public function aSeparatorOutsideTheSafeAlphabetIsRefused(string $separator): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(TenancyCode::InvalidOption->value);

        new CacheScope($separator);
    }
}
