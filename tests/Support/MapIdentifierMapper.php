<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Support;

use KaririCode\Tenancy\Contract\TenantIdentifierMapper;
use KaririCode\Tenancy\Enum\ResolutionStrategy;
use KaririCode\Tenancy\ValueObject\TenantId;

// ── Support: MapIdentifierMapper ─────────────────────────────────────
// Slugs to tenant ids, from an array; records what it was asked.
// ─────────────────────────────────────────────────────────────────────

final class MapIdentifierMapper implements TenantIdentifierMapper
{
    /** @var list<array{string, ResolutionStrategy}> */
    public array $asked = [];

    /** @param array<string, string> $ids slug => tenant id */
    public function __construct(private readonly array $ids) {}

    public function find(string $identifier, ResolutionStrategy $strategy): ?TenantId
    {
        $this->asked[] = [$identifier, $strategy];
        $id = $this->ids[$identifier] ?? null;

        return $id === null ? null : TenantId::fromString($id);
    }
}
