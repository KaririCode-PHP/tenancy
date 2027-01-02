<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Support;

use Psr\Log\AbstractLogger;
use Stringable;

// ── Support: RecordingLogger ─────────────────────────────────────────
// A PSR-3 logger that keeps every entry. Its parameters have names of
// their own, as PHP allows, so a call by name fails.
// ─────────────────────────────────────────────────────────────────────

final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{level: mixed, message: string, context: array<mixed>}> */
    public array $entries = [];

    /** @param array<mixed> $data */
    public function log(mixed $severity, string|Stringable $text, array $data = []): void
    {
        $this->entries[] = ['level' => $severity, 'message' => (string) $text, 'context' => $data];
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
