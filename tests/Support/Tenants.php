<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Support;

use KaririCode\Tenancy\Enum\TenantStatus;
use KaririCode\Tenancy\ValueObject\TenantContext;
use KaririCode\Tenancy\ValueObject\TenantId;

// ── Support: Tenants ─────────────────────────────────────────────────
// The tenants the suites use, by name.
// ─────────────────────────────────────────────────────────────────────

final class Tenants
{
    public const string ACME = '0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e';

    public const string GLOBEX = '0190a5c1-7a4e-7b2c-9d3e-000000000002';

    public const string INITECH = '0190a5c1-7a4e-7b2c-9d3e-000000000003';

    public static function id(string $id = self::ACME): TenantId
    {
        return TenantId::fromString($id);
    }

    public static function acme(TenantStatus $status = TenantStatus::Active): TenantContext
    {
        return TenantContext::forTenant(self::id(self::ACME), 'Acme', $status, 'tenant_acme');
    }

    public static function globex(): TenantContext
    {
        return TenantContext::forTenant(self::id(self::GLOBEX), 'Globex', TenantStatus::Active, 'tenant_globex');
    }

    public static function initech(): TenantContext
    {
        return TenantContext::forTenant(self::id(self::INITECH), 'Initech', TenantStatus::Active, 'tenant_initech');
    }
}
