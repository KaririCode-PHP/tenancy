<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Integration;

use KaririCode\Tenancy\ValueObject\TenantContext;

// ── Bridge: TenantSnapshot ───────────────────────────────────────────
// The tenant bound before a request, kept to be restored after it.
// ─────────────────────────────────────────────────────────────────────

/**
 * Holds what RuntimeTenantBridge::snapshot() captured: the tenant bound
 * when a request began, which is none in a normal worker. It mirrors
 * kariricode/runtime's SandboxSnapshot without depending on that package.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $bridge->restore(new TenantSnapshot(null)); // releases the tenant
 *
 * References: ADR-001.
 *
 * @api
 */
final readonly class TenantSnapshot
{
    public function __construct(public ?TenantContext $context) {}
}
