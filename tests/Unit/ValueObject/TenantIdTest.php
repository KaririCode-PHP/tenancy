<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Unit\ValueObject;

use KaririCode\Tenancy\Exception\TenancyCode;
use KaririCode\Tenancy\Exception\TenantResolutionException;
use KaririCode\Tenancy\ValueObject\TenantId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TenantIdTest extends TestCase
{
    private const string UUID = '0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e';

    #[Test]
    public function aCanonicalUuidIsAnId(): void
    {
        $id = TenantId::fromString(self::UUID);

        self::assertSame(self::UUID, $id->value);
        self::assertSame(self::UUID, (string) $id);
    }

    #[Test]
    public function upperCaseAndSurroundingSpaceAreNormalised(): void
    {
        self::assertSame(self::UUID, TenantId::fromString("  0190A5C1-7A4E-7B2C-9D3E-4F5A6B7C8D9E\n")->value);
    }

    #[Test]
    public function anyVersionAndTheNilUuidAreAccepted(): void
    {
        self::assertSame('00000000-0000-0000-0000-000000000000', TenantId::fromString('00000000-0000-0000-0000-000000000000')->value);
        self::assertSame('c232ab00-9414-11ec-b3c8-9f6bdeced846', TenantId::fromString('c232ab00-9414-11ec-b3c8-9f6bdeced846')->value);
    }

    /** @return iterable<string, array{string}> */
    public static function notCanonical(): iterable
    {
        yield 'empty' => [''];
        yield 'slug' => ['acme'];
        yield 'no hyphens' => ['0190a5c17a4e7b2c9d3e4f5a6b7c8d9e'];
        yield 'braces' => ['{0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e}'];
        yield 'urn' => ['urn:uuid:0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e'];
        yield 'one digit short' => ['0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9'];
        yield 'one digit long' => ['0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e0'];
        yield 'not hexadecimal' => ['0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9g'];
        yield 'newline inside' => ["0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e\n0"];
        yield 'credential' => ['sk_live_51Hx_secret_token'];
    }

    #[Test]
    #[DataProvider('notCanonical')]
    public function anythingElseIsRefusedWithoutRepeatingTheValue(string $raw): void
    {
        try {
            TenantId::fromString($raw);
            self::fail('accepted ' . json_encode($raw));
        } catch (TenantResolutionException $error) {
            self::assertSame(TenancyCode::InvalidTenantId, $error->errorCode);
            self::assertSame('[TN_9200] The tenant identifier is not a canonical UUID (8-4-4-4-12 hexadecimal digits).', $error->getMessage());
        }
    }

    #[Test]
    public function idsAreEqualByValue(): void
    {
        self::assertTrue(TenantId::fromString(self::UUID)->equals(TenantId::fromString(strtoupper(self::UUID))));
        self::assertFalse(TenantId::fromString(self::UUID)->equals(TenantId::fromString('0190a5c1-7a4e-7b2c-9d3e-000000000002')));
    }
}
