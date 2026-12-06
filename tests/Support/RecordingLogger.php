<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Support;

use Psr\Log\AbstractLogger;
use Stringable;

// ── Support: RecordingLogger ─────────────────────────────────────────
// A PSR-3 logger that keeps every entry.
// ─────────────────────────────────────────────────────────────────────

final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{level: mixed, message: string, context: array<mixed>}> */
    public array $entries = [];

    /** @param array<mixed> $context */
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $this->entries[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
    }

    /** @return list<string> the messages logged at $level */
    public function messages(string $level): array
    {
        return array_values(array_map(
            static fn(array $entry): string => $entry['message'],
            array_filter($this->entries, static fn(array $entry): bool => $entry['level'] === $level),
        ));
    }
}
