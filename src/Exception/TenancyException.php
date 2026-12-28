<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Exception;

use KaririCode\Exception\ErrorCode;
use Throwable;

// ── Exception: TenancyException ──────────────────────────────────────
// Marks every exception kariricode/tenancy throws.
// ─────────────────────────────────────────────────────────────────────

/**
 * Lets a caller catch whatever this package throws with one type, while
 * each concrete exception also belongs to one kariricode/contract family
 * (Protocol, NotFound, Validation, Runtime or Configuration) through its
 * kariricode/exception base, so an edge that maps families answers
 * without knowing this package.
 *
 * Preconditions: none.
 *
 * Thread-safety: implementations are exceptions, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Tenancy\Exception\TenancyCode;
 * use KaririCode\Tenancy\Exception\TenancyException;
 * use KaririCode\Tenancy\ValueObject\TenantId;
 *
 * try {
 *     TenantId::fromString('acme');
 * } catch (TenancyException $refused) {
 *     assert($refused->errorCode === TenancyCode::InvalidTenantId);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-008; kariricode/contract ADR-005 (exception families).
 *
 * @api
 */
interface TenancyException extends Throwable
{
    public ErrorCode $errorCode { get; }
}
