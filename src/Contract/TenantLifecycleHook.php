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
 * ```php
 * use KaririCode\Tenancy\Contract\TenantLifecycleHook;
 * use KaririCode\Tenancy\Core\Registry\TenantRegistry;
 * use KaririCode\Tenancy\ValueObject\TenantContext;
 * use KaririCode\Tenancy\ValueObject\TenantId;
 *
 * $hook = new class implements TenantLifecycleHook {
 *     public array $events = [];
 *     public function onTenantActivated(TenantContext $context): void { $this->events[] = 'on'; }
 *     public function onTenantDeactivated(TenantContext $previous): void { $this->events[] = 'off'; }
 * };
 *
 * $id = TenantId::fromString('0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e');
 * $acme = TenantContext::forTenant($id, 'Acme Corp', schemaName: 'tenant_acme');
 * (new TenantRegistry(hooks: [$hook]))->run($acme, static fn (): int => 1);
 *
 * assert($hook->events === ['on', 'off']);
 * ```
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
