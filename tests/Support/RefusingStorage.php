<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Support;

use KaririCode\Contract\Context\ContextStorage;
use KaririCode\Tenancy\Core\Registry\ProcessContextStorage;
use KaririCode\Tenancy\ValueObject\CurrentTenant;
use RuntimeException;

// ── Support: RefusingStorage ─────────────────────────────────────────
// A context storage of an application that fails to bind one tenant.
// ─────────────────────────────────────────────────────────────────────

final class RefusingStorage implements ContextStorage
{
    /** The id of the tenant whose binding fails, or null for none. */
    public ?string $refused = null;

    /** Whether the release of a tenant fails. */
    public bool $releaseFails = false;

    private readonly ProcessContextStorage $storage;

    public function __construct()
    {
        $this->storage = new ProcessContextStorage();
    }

    public function store(string $type, object $value): void
    {
        if ($this->refused !== null && $value instanceof CurrentTenant && $value->context?->id->value === $this->refused) {
            throw new RuntimeException('the storage failed');
        }

        if ($this->releaseFails && $value instanceof CurrentTenant && $value->context === null) {
            throw new RuntimeException('the storage failed');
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
