<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\ValueObject;

use KaririCode\Tenancy\Enum\ResolutionStrategy;

// ── ValueObject: ResolutionResult ────────────────────────────────────
// What one resolver found in a request, or why it found nothing.
// ─────────────────────────────────────────────────────────────────────

/**
 * Answers one resolver's attempt: either the raw identifier it found and
 * where, or that it found nothing and why. An unresolved result is a
 * value, not null, so the chain never checks for null.
 *
 * The trace names the source (a header, a claim, a path index) or the
 * reason; it never repeats a value from the request, because it reaches
 * logs and exception messages (ADR-002).
 *
 * Preconditions: built only through found() and unresolved().
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Tenancy\Enum\ResolutionStrategy;
 * use KaririCode\Tenancy\ValueObject\ResolutionResult;
 *
 * $found = ResolutionResult::found('acme', ResolutionStrategy::Subdomain, 'host label 1');
 * $missed = ResolutionResult::unresolved(ResolutionStrategy::Header, 'header absent');
 *
 * assert($found->resolved && $found->rawTenantId === 'acme');
 * assert(!$missed->resolved && $missed->rawTenantId === null);
 * ```
 *
 * References: ADR-002.
 *
 * @api
 */
final readonly class ResolutionResult
{
    private function __construct(
        public bool $resolved,
        public ?string $rawTenantId,
        public ResolutionStrategy $strategy,
        public string $trace,
    ) {}

    public static function found(string $rawTenantId, ResolutionStrategy $strategy, string $trace = ''): self
    {
        return new self(resolved: true, rawTenantId: $rawTenantId, strategy: $strategy, trace: $trace);
    }

    public static function unresolved(ResolutionStrategy $strategy, string $reason = ''): self
    {
        return new self(resolved: false, rawTenantId: null, strategy: $strategy, trace: $reason);
    }
}
