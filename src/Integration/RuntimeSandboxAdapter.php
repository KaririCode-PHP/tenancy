<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Integration;

use KaririCode\Runtime\Contract\Sandboxable;
use KaririCode\Runtime\Core\Sandbox\SandboxSnapshot;

// ── Bridge: RuntimeSandboxAdapter ────────────────────────────────────
// Registers the tenant with kariricode/runtime's RequestSandbox.
// ─────────────────────────────────────────────────────────────────────

/**
 * Implements kariricode/runtime's Sandboxable for RuntimeTenantBridge, so
 * the runtime's RequestSandbox, whose register() is typed, releases the
 * tenant after every request of a persistent worker. The provider
 * registers it only when the runtime is installed and its RequestSandbox
 * is bound, so the runtime stays optional (ADR-001).
 *
 * restore() fails closed: a snapshot this adapter did not capture
 * releases the tenant instead of binding unknown data.
 *
 * Preconditions: kariricode/runtime 5.0 or later is installed.
 *
 * Thread-safety: immutable; RequestSandbox calls it between requests,
 * one request at a time.
 *
 * Side effects: restore() binds or releases the tenant in the registry,
 * through the bridge.
 *
 * Example:
 *
 *     $sandbox->register(RuntimeSandboxAdapter::SERVICE_ID, new RuntimeSandboxAdapter(new RuntimeTenantBridge($registry)));
 *
 * References: ADR-001; kariricode/runtime ADR-002 (RequestSandbox).
 *
 * @api
 */
final readonly class RuntimeSandboxAdapter implements Sandboxable
{
    public const string SERVICE_ID = 'tenancy.tenant';

    public function __construct(private RuntimeTenantBridge $bridge) {}

    #[\Override]
    public function snapshot(): SandboxSnapshot
    {
        return SandboxSnapshot::capture(self::SERVICE_ID, ['tenant' => $this->bridge->snapshot()]);
    }

    #[\Override]
    public function restore(SandboxSnapshot $snapshot): void
    {
        $this->bridge->restore(self::capturedOrEmpty($snapshot->state['tenant'] ?? null));
    }

    /** What this adapter captured, or a snapshot without a tenant for any other data. */
    private static function capturedOrEmpty(mixed $tenant): TenantSnapshot
    {
        return $tenant instanceof TenantSnapshot ? $tenant : new TenantSnapshot(null);
    }
}
