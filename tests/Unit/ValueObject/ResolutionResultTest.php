<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Unit\ValueObject;

use KaririCode\Tenancy\Enum\ResolutionStrategy;
use KaririCode\Tenancy\Tests\Support\Tenants;
use KaririCode\Tenancy\ValueObject\CurrentTenant;
use KaririCode\Tenancy\ValueObject\ResolutionResult;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ResolutionResultTest extends TestCase
{
    #[Test]
    public function aFoundResultCarriesTheRawIdentifierAndItsSource(): void
    {
        $result = ResolutionResult::found(rawTenantId: 'acme', strategy: ResolutionStrategy::Subdomain, trace: 'host label 1');

        self::assertTrue($result->resolved);
        self::assertSame('acme', $result->rawTenantId);
        self::assertSame(ResolutionStrategy::Subdomain, $result->strategy);
        self::assertSame('host label 1', $result->trace);
        self::assertSame('', ResolutionResult::found('acme', ResolutionStrategy::Subdomain)->trace);
    }

    #[Test]
    public function anUnresolvedResultCarriesTheReasonAndNoIdentifier(): void
    {
        $result = ResolutionResult::unresolved(ResolutionStrategy::Header, 'header X-Tenant-ID absent');

        self::assertFalse($result->resolved);
        self::assertNull($result->rawTenantId);
        self::assertSame(ResolutionStrategy::Header, $result->strategy);
        self::assertSame('header X-Tenant-ID absent', $result->trace);
        self::assertSame('', ResolutionResult::unresolved(ResolutionStrategy::Header)->trace);
    }

    #[Test]
    public function theCurrentTenantSlotHoldsAContextOrNone(): void
    {
        self::assertNull((new CurrentTenant())->context);
        self::assertSame(Tenants::ACME, (new CurrentTenant(Tenants::acme()))->context?->id->value);
    }
}
