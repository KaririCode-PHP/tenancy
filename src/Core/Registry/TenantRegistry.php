<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Core\Registry;

use Closure;
use KaririCode\Contract\Context\ContextStorage;
use KaririCode\Tenancy\Contract\TenantLifecycleHook;
use KaririCode\Tenancy\Exception\TenancyCode;
use KaririCode\Tenancy\Exception\TenantLifecycleException;
use KaririCode\Tenancy\ValueObject\CurrentTenant;
use KaririCode\Tenancy\ValueObject\TenantContext;
use Throwable;

// ── Registry: TenantRegistry ─────────────────────────────────────────
// Binds the tenant of the request and drives the lifecycle hooks.
// ─────────────────────────────────────────────────────────────────────

/**
 * The one place where the tenant of a request is bound and released. The
 * binding lives in the kariricode/contract ContextStorage (slot
 * CurrentTenant), so each request, coroutine or fiber sees its own tenant
 * and a runtime that clears the storage after a request leaves no tenant
 * behind (Spec V4.3.3 §12). The bridges read it on every call.
 *
 *   set()   releases the previous tenant, binds the new one, then
 *           activates the hooks in order; if one fails, the hooks already
 *           activated are deactivated in reverse and nothing stays bound
 *           (9211).
 *   clear() unbinds, then deactivates the hooks in reverse; every hook
 *           runs even when some fail (9212).
 *   run()   binds a tenant for one unit of work (a job, a command) and
 *           restores the previous binding afterwards, even on failure.
 *
 * Hooks act on process-wide resources (a pooled connection's session), so
 * the registry remembers which tenant they are activated for. That record
 * is the state of those resources, not of the request: a storage cleared
 * from outside (a queue between jobs, a runtime after a request) still
 * gets its hooks deactivated on the next set() or clear() (ADR-009).
 *
 * Preconditions: hooks are given at construction and never call set() or
 * clear(); the ContextStorage is the one of the current request,
 * coroutine or fiber.
 *
 * Thread-safety: bindings follow the ContextStorage; hooks assume one
 * request at a time per process (ADR-005).
 *
 * Side effects: set(), clear() and run() write the storage slot and run
 * the hooks.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Tenancy\Core\Registry\TenantRegistry;
 * use KaririCode\Tenancy\ValueObject\TenantContext;
 * use KaririCode\Tenancy\ValueObject\TenantId;
 *
 * $id = TenantId::fromString('0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e');
 * $acme = TenantContext::forTenant($id, 'Acme Corp', schemaName: 'tenant_acme');
 * $registry = new TenantRegistry();
 *
 * $schema = $registry->run($acme, static fn (TenantContext $tenant): string => $tenant->schemaName);
 *
 * assert($schema === 'tenant_acme');
 * assert(!$registry->hasContext());
 * ```
 *
 * References: ADR-001; ADR-005; ADR-009; kariricode/contract ADR-005.
 *
 * @api
 */
final class TenantRegistry
{
    /** The tenant the hooks are activated for, or null. */
    private ?TenantContext $activated = null;

    /** @param list<TenantLifecycleHook> $hooks activated in this order, deactivated in reverse */
    public function __construct(
        private readonly ContextStorage $context = new ProcessContextStorage(),
        private readonly array $hooks = [],
    ) {}

    // ── Transitions ──────────────────────────────────────────────────────

    /**
     * @throws TenantLifecycleException 9211 when a hook fails to activate, 9212 when releasing the previous tenant fails
     */
    public function set(TenantContext $context): void
    {
        // Without hooks nothing reacts to the release: the new binding takes the place of the old one.
        if ($this->hooks === []) {
            try {
                $this->context->store(CurrentTenant::class, new CurrentTenant($context));
            } catch (Throwable $failure) {
                // The storage refused the new tenant: the one before it must not stay bound.
                $this->unbind();

                throw $failure;
            }

            return;
        }

        $this->clear();
        $this->context->store(CurrentTenant::class, new CurrentTenant($context));
        $this->activated = $context;
        $activated = [];

        foreach ($this->hooks as $hook) {
            try {
                $hook->onTenantActivated($context);
            } catch (Throwable $failure) {
                $this->unbind();

                throw TenantLifecycleException::activationFailed($context->id, [$failure, ...self::deactivate(array_reverse($activated), $context)]);
            }

            $activated[] = $hook;
        }
    }

    /**
     * @throws TenantLifecycleException 9212 when hooks fail to deactivate; nothing is bound regardless
     */
    public function clear(): void
    {
        $previous = $this->activated;
        $this->unbind();

        if ($previous === null) {
            return;
        }

        $failures = self::deactivate(array_reverse($this->hooks), $previous);

        if ($failures !== []) {
            throw TenantLifecycleException::deactivationFailed($previous->id, $failures);
        }
    }

    /**
     * Binds $context while $work runs, then binds again the tenant that
     * was bound before, or none, also when $work throws, and when a hook
     * refuses $context (9211) and the others undo that without a failure.
     * A failure of the hooks when the binding is restored takes the place
     * of the first one.
     *
     * @template T
     *
     * @param Closure(TenantContext): T $work
     *
     * @return T
     *
     * @throws TenantLifecycleException 9211, 9212
     */
    public function run(TenantContext $context, Closure $work): mixed
    {
        $previous = $this->currentOrNull();
        try {
            $this->set($context);
        } catch (TenantLifecycleException $error) {
            // After a failed release or rollback, what the hooks hold is not known
            if ($previous !== null && $error->errorCode === TenancyCode::HookActivationFailed && count($error->failures) === 1) {
                $this->set($previous);
            }

            throw $error;
        }

        try {
            return $work($context);
        } finally {
            $previous === null ? $this->clear() : $this->set($previous);
        }
    }

    // ── Read ─────────────────────────────────────────────────────────────

    /** @throws TenantLifecycleException 9210 when no tenant is bound */
    public function current(): TenantContext
    {
        return $this->context->find(CurrentTenant::class)->context ?? throw TenantLifecycleException::noTenantBound();
    }

    public function currentOrNull(): ?TenantContext
    {
        return $this->context->find(CurrentTenant::class)?->context;
    }

    public function hasContext(): bool
    {
        return $this->currentOrNull() !== null;
    }

    // ── Private ──────────────────────────────────────────────────────────

    private function unbind(): void
    {
        // The write comes first: when the storage fails, the next set() or clear() still deactivates the hooks.
        $this->context->store(CurrentTenant::class, new CurrentTenant());
        $this->activated = null;
    }

    /**
     * Runs every hook, even when some fail, and returns the failures.
     *
     * @param list<TenantLifecycleHook> $hooks
     *
     * @return list<Throwable>
     */
    private static function deactivate(array $hooks, TenantContext $previous): array
    {
        $failures = [];

        foreach ($hooks as $hook) {
            try {
                $hook->onTenantDeactivated($previous);
            } catch (Throwable $failure) {
                $failures[] = $failure;
            }
        }

        return $failures;
    }
}
