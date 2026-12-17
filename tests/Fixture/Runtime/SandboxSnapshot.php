<?php

declare(strict_types=1);

namespace KaririCode\Runtime\Core\Sandbox;

use DateTimeImmutable;

// ── Stand-in: SandboxSnapshot ────────────────────────────────────────
// kariricode/runtime 4.0.5's snapshot, loaded only while it is absent.
// ─────────────────────────────────────────────────────────────────────

final readonly class SandboxSnapshot
{
    /** @param array<string, mixed> $state */
    public function __construct(
        public string $serviceId,
        public array $state,
        public DateTimeImmutable $capturedAt,
    ) {}

    /** @param array<string, mixed> $state */
    public static function capture(string $serviceId, array $state): self
    {
        return new self(serviceId: $serviceId, state: $state, capturedAt: new DateTimeImmutable());
    }
}
