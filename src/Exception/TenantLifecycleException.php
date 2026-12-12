<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Exception;

use KaririCode\Exception\RuntimeException;
use KaririCode\Tenancy\ValueObject\TenantId;
use Throwable;

// ── Exception: TenantLifecycleException ──────────────────────────────
// The registry has no tenant, or its hooks failed (9210–9212).
// ─────────────────────────────────────────────────────────────────────

/**
 * Reports tenant-scoped code that ran with no tenant bound (9210), a
 * lifecycle hook that failed while a tenant was activated, after which
 * the hooks already activated were deactivated and nothing is bound
 * (9211), or hooks that failed while a tenant was released, after which
 * nothing is bound but the resources those hooks manage may still hold
 * the tenant's state, so a persistent worker should be recycled (9212).
 *
 * $failures holds every underlying failure in the order they happened;
 * the first is also the previous exception.
 *
 * Preconditions: built only through the named constructors.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $registry->clear();
 *     } catch (TenantLifecycleException $e) {
 *         $failures = $e->failures; // each hook that failed
 *     }
 *
 * References: ADR-005; ADR-008.
 *
 * @api
 */
final class TenantLifecycleException extends RuntimeException implements TenancyException
{
    /** @var list<Throwable> */
    public private(set) array $failures = [];

    public static function noTenantBound(): self
    {
        return new self(TenancyCode::NoTenantBound, 'No tenant is bound: tenant-scoped code ran before TenantMiddleware or TenantRegistry::set().');
    }

    /** @param non-empty-list<Throwable> $failures the activation failure first, then any failure of the rollback */
    public static function activationFailed(TenantId $id, array $failures): self
    {
        return self::withFailures(
            error: new self(
                errorCode: TenancyCode::HookActivationFailed,
                message: 'A lifecycle hook failed while tenant ' . self::quote($id->value) . ' was activated; the hooks already activated were deactivated and no tenant is bound.',
                previous: $failures[0],
            ),
            failures: $failures,
        );
    }

    /** @param non-empty-list<Throwable> $failures */
    public static function deactivationFailed(TenantId $id, array $failures): self
    {
        return self::withFailures(
            error: new self(
                errorCode: TenancyCode::HookDeactivationFailed,
                message: 'Lifecycle hooks failed while tenant ' . self::quote($id->value) . ' was released; no tenant is bound, but the resources those hooks manage may keep its state: recycle the worker.',
                previous: $failures[0],
            ),
            failures: $failures,
        );
    }

    /** @param non-empty-list<Throwable> $failures */
    private static function withFailures(self $error, array $failures): self
    {
        $error->failures = $failures;

        return $error;
    }
}
