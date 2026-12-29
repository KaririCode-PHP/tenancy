<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Enum;

// ── Enum: TenantStatus ───────────────────────────────────────────────
// Lifecycle state of a tenant, as the tenant store keeps it.
// ─────────────────────────────────────────────────────────────────────

/**
 * Says whether a tenant may be served: only an active tenant processes
 * requests, and a terminated one never returns to active.
 *
 * ARFA 1.3 E-003: backed because the tenant store persists the value and
 * the loader maps it back with TenantStatus::from().
 *
 * Preconditions: none; the cases are constants.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Tenancy\Enum\TenantStatus;
 *
 * $status = TenantStatus::from('suspended');
 *
 * assert(!$status->allowsRequests() && !$status->isTerminal());
 * assert(TenantStatus::Terminated->isTerminal());
 * ```
 *
 * References: SPEC-001 §2.1.
 *
 * @api
 */
enum TenantStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Provisioning = 'provisioning';
    case Terminated = 'terminated';

    /** Only an active tenant processes requests. */
    public function allowsRequests(): bool
    {
        return $this === self::Active;
    }

    /** A terminated tenant never returns to active. */
    public function isTerminal(): bool
    {
        return $this === self::Terminated;
    }
}
