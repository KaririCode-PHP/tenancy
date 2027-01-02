<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Exception;

use KaririCode\Exception\RuntimeException;
use KaririCode\Tenancy\ValueObject\TenantId;

// ── Exception: TenantHeldByTransactionException ──────────────────────
// A tenant was released while a transaction could bring it back (9213).
// ─────────────────────────────────────────────────────────────────────

/**
 * Reports a tenant released while a transaction was open that began, at its
 * level, after the tenant was activated. PostgreSQL undoes the release when
 * that transaction is rolled back, and the session has the tenant again.
 *
 * DatabaseConnectionHook has reset the session when it throws this, and
 * TenantRegistry reports it as one of the failures of
 * TenantLifecycleException 9212, with no tenant bound: recycle the worker,
 * and end every transaction before the tenant is released.
 *
 * Preconditions: built only through the named constructor.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Tenancy\Exception\TenancyCode;
 * use KaririCode\Tenancy\Exception\TenantHeldByTransactionException;
 * use KaririCode\Tenancy\ValueObject\TenantId;
 *
 * $id = TenantId::fromString('0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e');
 *
 * assert(TenantHeldByTransactionException::onRelease($id)->errorCode === TenancyCode::TenantHeldByTransaction);
 * ```
 *
 * References: ADR-008; ADR-010.
 *
 * @api
 */
final class TenantHeldByTransactionException extends RuntimeException implements TenancyException
{
    private function __construct(string $message, public readonly TenantId $tenantId)
    {
        parent::__construct(errorCode: TenancyCode::TenantHeldByTransaction, message: $message);
    }

    public static function onRelease(TenantId $id): self
    {
        return new self('Tenant ' . self::quote($id->value) . ' was released inside a transaction that began after it was bound: a rollback gives the tenant back to the session. End the transaction first.', $id);
    }
}
