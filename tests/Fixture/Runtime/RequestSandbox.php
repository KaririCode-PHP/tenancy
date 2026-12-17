<?php

declare(strict_types=1);

namespace KaririCode\Runtime\Core\Sandbox;

use KaririCode\Runtime\Contract\Sandboxable;
use Throwable;

// ── Stand-in: RequestSandbox ─────────────────────────────────────────
// kariricode/runtime 4.0.5's sandbox, loaded only while it is absent.
// ─────────────────────────────────────────────────────────────────────

/**
 * Same register(), before() and after() as the release; after() restores
 * every service, then rethrows the first failure, where the release wraps
 * it in its SandboxException (RT_9430).
 */
final class RequestSandbox
{
    /** @var array<string, Sandboxable> */
    private array $services = [];

    public function register(string $id, Sandboxable $service): void
    {
        $this->services[$id] = $service;
    }

    /** @return array<string, SandboxSnapshot> */
    public function before(): array
    {
        $snapshots = [];

        foreach ($this->services as $id => $service) {
            $snapshots[$id] = $service->snapshot();
        }

        return $snapshots;
    }

    /** @param array<string, SandboxSnapshot> $snapshots */
    public function after(array $snapshots): void
    {
        $firstFailure = null;

        foreach ($snapshots as $id => $snapshot) {
            try {
                ($this->services[$id] ?? null)?->restore($snapshot);
            } catch (Throwable $failure) {
                $firstFailure ??= $failure;
            }
        }

        if ($firstFailure !== null) {
            throw $firstFailure;
        }
    }
}
