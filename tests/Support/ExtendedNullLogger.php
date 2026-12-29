<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Support;

use Psr\Log\NullLogger;
use Stringable;

// ── Support: ExtendedNullLogger ──────────────────────────────────────
// A logger of an application that extends NullLogger and keeps entries.
// ─────────────────────────────────────────────────────────────────────

final class ExtendedNullLogger extends NullLogger
{
    /** @var list<string> */
    public array $messages = [];

    /** @param array<mixed> $context */
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $this->messages[] = (string) $message;
    }
}
