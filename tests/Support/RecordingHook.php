<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Support;

use ArrayObject;
use KaririCode\Tenancy\Contract\TenantLifecycleHook;
use KaririCode\Tenancy\ValueObject\TenantContext;
use RuntimeException;

// ── Support: RecordingHook ───────────────────────────────────────────
// A lifecycle hook that writes each transition to a shared journal.
// ─────────────────────────────────────────────────────────────────────

/**
 * Appends `name+Tenant` on activation and `name-Tenant` on deactivation,
 * then fails if it was told to.
 */
final readonly class RecordingHook implements TenantLifecycleHook
{
    /** @param ArrayObject<int, string> $journal */
    public function __construct(
        private string $name,
        private ArrayObject $journal,
        private bool $failOnActivation = false,
        private bool $failOnDeactivation = false,
    ) {}

    public function onTenantActivated(TenantContext $context): void
    {
        $this->journal->append("{$this->name}+{$context->name}");

        if ($this->failOnActivation) {
            throw new RuntimeException("{$this->name} failed to activate");
        }
    }

    public function onTenantDeactivated(TenantContext $previous): void
    {
        $this->journal->append("{$this->name}-{$previous->name}");

        if ($this->failOnDeactivation) {
            throw new RuntimeException("{$this->name} failed to deactivate");
        }
    }
}
