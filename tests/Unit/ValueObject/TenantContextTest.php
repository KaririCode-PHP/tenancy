<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Unit\ValueObject;

use KaririCode\Tenancy\Enum\TenantStatus;
use KaririCode\Tenancy\Exception\InvalidTenantContextException;
use KaririCode\Tenancy\Exception\TenancyCode;
use KaririCode\Tenancy\Tests\Support\Tenants;
use KaririCode\Tenancy\ValueObject\TenantContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TenantContextTest extends TestCase
{
    #[Test]
    public function forTenantDerivesTheSchemaAndTheCachePrefixFromTheId(): void
    {
        $context = TenantContext::forTenant(Tenants::id(), 'Acme');

        self::assertSame(Tenants::ACME, $context->id->value);
        self::assertSame('Acme', $context->name);
        self::assertSame(TenantStatus::Active, $context->status);
        self::assertSame(Tenants::ACME, $context->schemaName);
        self::assertSame('t_' . Tenants::ACME, $context->cachePrefix);
        self::assertSame([], $context->metadata);
    }

    #[Test]
    public function forTenantTakesAStatusAndASchema(): void
    {
        $context = TenantContext::forTenant(Tenants::id(), 'Acme', TenantStatus::Suspended, 'tenant_acme');

        self::assertSame(TenantStatus::Suspended, $context->status);
        self::assertSame('tenant_acme', $context->schemaName);
    }

    #[Test]
    public function withMetadataReturnsACopyWithTheMetadata(): void
    {
        $context = TenantContext::forTenant(Tenants::id(), 'Acme', TenantStatus::Active, 'tenant_acme');
        $withPlan = $context->withMetadata(['plan' => 'enterprise']);

        self::assertSame([], $context->metadata);
        self::assertSame(['plan' => 'enterprise'], $withPlan->metadata);
        self::assertEquals(
            [$context->id, $context->name, $context->status, $context->schemaName, $context->cachePrefix],
            [$withPlan->id, $withPlan->name, $withPlan->status, $withPlan->schemaName, $withPlan->cachePrefix],
        );
    }

    #[Test]
    public function metaValueReturnsAStoredNullAndTheDefaultOnlyForAnAbsentKey(): void
    {
        $context = Tenants::acme()->withMetadata(['plan' => 'enterprise', 'limit' => null]);

        self::assertSame('enterprise', $context->metaValue('plan', 'free'));
        self::assertNull($context->metaValue('limit', 100));
        self::assertSame(100, $context->metaValue('quota', 100));
        self::assertNull($context->metaValue('quota'));
    }

    #[Test]
    public function onlyAnActiveContextIsActive(): void
    {
        self::assertTrue(Tenants::acme()->isActive());
        self::assertFalse(Tenants::acme(TenantStatus::Provisioning)->isActive());
    }

    #[Test]
    public function theStringFormNamesTheTenant(): void
    {
        self::assertSame('TenantContext(' . Tenants::ACME . ', Acme, suspended)', (string) Tenants::acme(TenantStatus::Suspended));
    }

    #[Test]
    public function aCustomCachePrefixIsKept(): void
    {
        $context = new TenantContext(id: Tenants::id(), name: 'Acme', status: TenantStatus::Active, schemaName: 'tenant_acme', cachePrefix: 'acme.v2-x_Y9');

        self::assertSame('acme.v2-x_Y9', $context->cachePrefix);
    }

    #[Test]
    public function aSchemaNameOfSixtyThreeBytesIsAccepted(): void
    {
        $name = str_repeat('a', 61) . 'é'; // 61 + 2 bytes

        self::assertSame($name, TenantContext::forTenant(Tenants::id(), 'Acme', TenantStatus::Active, $name)->schemaName);
    }

    /** @return iterable<string, array{string, string}> */
    public static function schemaNamesThatCannotIsolate(): iterable
    {
        yield 'empty' => ['', 'must not be empty'];
        yield 'NUL byte' => ["tenant\0acme", 'must not contain a NUL byte'];
        yield '64 bytes, cut by PostgreSQL' => [str_repeat('a', 64), 'is longer than the 63 bytes PostgreSQL keeps of an identifier'];
        yield '63 characters, 64 bytes' => [str_repeat('a', 62) . 'é', 'is longer than the 63 bytes PostgreSQL keeps of an identifier'];
        yield 'the schema of the account' => ['$user', 'must not be "$user", which PostgreSQL reads as the schema named after the account'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('schemaNamesThatCannotIsolate')]
    public function aSchemaNameThatCannotIsolateIsRefused(string $schemaName, string $constraint): void
    {
        try {
            TenantContext::forTenant(Tenants::id(), 'Acme', TenantStatus::Active, $schemaName);
            self::fail('accepted');
        } catch (InvalidTenantContextException $error) {
            self::assertSame(TenancyCode::InvalidSchemaName, $error->errorCode);
            self::assertStringEndsWith(" {$constraint}.", $error->getMessage());
        }
    }

    /** @return iterable<string, array{string}> */
    public static function cachePrefixesThatCannotIsolate(): iterable
    {
        yield 'empty' => [''];
        yield 'PSR-16 reserved colon' => ['t:acme'];
        yield 'PSR-16 reserved braces' => ['{acme}'];
        yield 'space' => ['t acme'];
        yield 'trailing newline' => ["t_acme\n"];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('cachePrefixesThatCannotIsolate')]
    public function aCachePrefixOutsideTheSafeAlphabetIsRefused(string $prefix): void
    {
        $this->expectException(InvalidTenantContextException::class);
        $this->expectExceptionCode(TenancyCode::InvalidCachePrefix->value);

        new TenantContext(id: Tenants::id(), name: 'Acme', status: TenantStatus::Active, schemaName: 'tenant_acme', cachePrefix: $prefix);
    }
}
