<?php

declare(strict_types=1);

namespace KaririCode\Runtime\Contract;

use KaririCode\Runtime\Core\Sandbox\SandboxSnapshot;

// ── Stand-in: Sandboxable ────────────────────────────────────────────
// kariricode/runtime 4.0.5's contract, loaded only while it is absent.
// ─────────────────────────────────────────────────────────────────────

interface Sandboxable
{
    public function snapshot(): SandboxSnapshot;

    public function restore(SandboxSnapshot $snapshot): void;
}
