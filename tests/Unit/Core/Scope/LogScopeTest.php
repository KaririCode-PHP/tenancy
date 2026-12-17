<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Unit\Core\Scope;

use KaririCode\Tenancy\Exception\TenancyCode;
use KaririCode\Tenancy\Exception\UnsupportedSubjectException;
use KaririCode\Tenancy\Core\Scope\LogScope;
use KaririCode\Tenancy\Tests\Support\Tenants;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LogScopeTest extends TestCase
{
    #[Test]
    public function theTenantIsAddedToTheLogContext(): void
    {
        self::assertSame(
            ['order' => 42, 'tenant_id' => Tenants::ACME, 'tenant_name' => 'Acme'],
            (new LogScope())->enrich(['order' => 42], Tenants::acme()),
        );
    }

    #[Test]
    public function keysTheApplicationSetWin(): void
    {
        self::assertSame(
            ['tenant_id' => Tenants::GLOBEX, 'tenant_name' => 'Acme'],
            (new LogScope())->enrich(['tenant_id' => Tenants::GLOBEX], Tenants::acme()),
        );
    }

    #[Test]
    public function integerKeysAreKept(): void
    {
        self::assertSame(
            [7 => 'first', 'tenant_id' => Tenants::ACME, 'tenant_name' => 'Acme'],
            (new LogScope())->enrich([7 => 'first'], Tenants::acme()),
        );
    }

    #[Test]
    public function applyEnrichesAnArray(): void
    {
        self::assertSame(['tenant_id' => Tenants::ACME, 'tenant_name' => 'Acme'], (new LogScope())->apply([], Tenants::acme()));
    }

    #[Test]
    public function applyRefusesAnythingButAnArray(): void
    {
        $this->expectException(UnsupportedSubjectException::class);
        $this->expectExceptionCode(TenancyCode::UnsupportedSubject->value);
        $this->expectExceptionMessage(LogScope::class . ' cannot apply to a subject of type string.');

        (new LogScope())->apply('message', Tenants::acme());
    }
}
