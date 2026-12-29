<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Support;

use KaririCode\Contract\Context\ContextStorage;
use KaririCode\Tenancy\Core\Registry\ProcessContextStorage;
use KaririCode\Tenancy\ValueObject\CurrentTenant;

// ── Support: RecordingStorage ────────────────────────────────────────
// A context storage that keeps the tenant of every write.
// ─────────────────────────────────────────────────────────────────────

final class RecordingStorage implements ContextStorage
{
    /** @var list<?string> the id of the tenant that each write bound, or null for a release */
    public array $tenants = [];

    private readonly ProcessContextStorage $storage;

    public function __construct()
    {
        $this->storage = new ProcessContextStorage();
    }

    public function store(string $type, object $value): void
    {
        if ($value instanceof CurrentTenant) {
            $this->tenants[] = $value->context?->id->value;
        }

        $this->storage->store($type, $value);
    }

    public function find(string $type): ?object
    {
        return $this->storage->find($type);
    }

    public function clear(): void
    {
        $this->storage->clear();
    }
}
