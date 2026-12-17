<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Core\Scope;

use KaririCode\Tenancy\Contract\TenantScope;
use KaririCode\Tenancy\Exception\UnsupportedSubjectException;
use KaririCode\Tenancy\ValueObject\TenantContext;

// ── Scope: LogScope ──────────────────────────────────────────────────
// Adds the tenant to a PSR-3 log context.
// ─────────────────────────────────────────────────────────────────────

/**
 * Adds `tenant_id` and `tenant_name` to a log context, so every entry of
 * a request can be traced to its tenant. A key the application set wins:
 * an audit entry may name another tenant on purpose.
 *
 * Preconditions: apply() takes an array, or throws
 * UnsupportedSubjectException (9220).
 *
 * Thread-safety: immutable and shared.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $scope->enrich(['order' => 42], $context);
 *     // ['order' => 42, 'tenant_id' => '0190a5c1-…', 'tenant_name' => 'Acme Corp']
 *
 * References: ADR-003; PSR-3 §1.3 (context).
 *
 * @see https://www.php-fig.org/psr/psr-3/
 *
 * @api
 */
final readonly class LogScope implements TenantScope
{
    #[\Override]
    public function apply(mixed $subject, TenantContext $context): mixed
    {
        return is_array($subject)
            ? $this->enrich($subject, $context)
            : throw UnsupportedSubjectException::forScope(self::class, get_debug_type($subject));
    }

    /**
     * @param array<mixed> $logContext
     *
     * @return array<mixed>
     */
    public function enrich(array $logContext, TenantContext $context): array
    {
        return $logContext + ['tenant_id' => $context->id->value, 'tenant_name' => $context->name];
    }
}
