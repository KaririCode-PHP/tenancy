<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Contract;

use KaririCode\Tenancy\ValueObject\TenantContext;

// ── Contract: TenantLifecycleHook ────────────────────────────────────
// Reacts when TenantRegistry activates or releases a tenant.
// ─────────────────────────────────────────────────────────────────────

/**
 * The port of a service that must follow tenant switches: set the
 * search_path or the row-level security parameter of a pooled connection
 * (DatabaseConnectionHook), pick a tenant's connection, drop a memo. The
 * registry calls every hook on every transition, whoever drives it: the
 * middleware, the worker sandbox, a queue job.
 *
 * The contract is symmetric: each onTenantActivated() that returns is
 * matched by exactly one onTenantDeactivated(), which receives the context
 * being released, so a hook keeps no tenant of its own. When an
 * activation throws, the hooks already activated are deactivated in
 * reverse order and nothing is bound.
 *
 * Preconditions: hooks never call TenantRegistry::set() or clear();
 * they run synchronously on every request, so they stay cheap.
 *
 * Thread-safety: hooks act on process-wide resources, such as a pooled
 * connection's session, so they assume one request at a time per process;
 * kariricode/runtime serves requests that way (ADR-005, ADR-009).
 *
 * Side effects: those of the hook, on the resource it manages.
 *
 * Example:
 *
 *     $registry = new TenantRegistry(hooks: [new DatabaseConnectionHook($connection, $scope)]);
 *
 * References: ADR-005; spatie/laravel-multitenancy SwitchTenantTask;
 * stancl/tenancy bootstrappers.
 *
 * @api
 */
interface TenantLifecycleHook
{
    public function onTenantActivated(TenantContext $context): void;

    public function onTenantDeactivated(TenantContext $previous): void;
}
