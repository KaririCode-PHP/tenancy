<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Support;

use KaririCode\Tenancy\Contract\TenantLoader;
use KaririCode\Tenancy\ValueObject\TenantContext;
use KaririCode\Tenancy\ValueObject\TenantId;

// ── Support: MapLoader ───────────────────────────────────────────────
// A tenant store in an array, keyed by tenant id.
// ─────────────────────────────────────────────────────────────────────

final readonly class MapLoader implements TenantLoader
{
    /** @var array<string, TenantContext> */
    private array $tenants;

    public function __construct(TenantContext ...$tenants)
    {
        $byId = [];

        foreach ($tenants as $tenant) {
            $byId[$tenant->id->value] = $tenant;
        }

        $this->tenants = $byId;
    }

    public function find(TenantId $id): ?TenantContext
    {
        return $this->tenants[$id->value] ?? null;
    }
}
