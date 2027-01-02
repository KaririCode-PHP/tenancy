<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Exception;

use KaririCode\Exception\CodeBlock;
use KaririCode\Exception\ErrorCode;

// ── Exception: TenancyCode ───────────────────────────────────────────
// Every code this package throws, inside block TN 9200–9299.
// ─────────────────────────────────────────────────────────────────────

/**
 * Names each failure the package can throw, inside the block
 * kariricode/exception's CODE-BLOCKS.md records for kariricode/tenancy:
 * 9200–9209 identifying the tenant of a request, 9210–9219 the registry
 * and its lifecycle hooks, 9220–9229 the scopes and the isolation data
 * of a tenant context, 9230–9239 the tenant loader, 9240–9249
 * configuration. 9230 is not used: the 4.0.1 draft raised it for a
 * missing loader, which is now a constructor argument (ADR-008).
 *
 * ARFA 1.3 E-003: backed because getCode() reads the integer through
 * kariricode/exception's ErrorCode, and TenantMiddleware writes it into
 * the response body.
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
 * use KaririCode\Tenancy\Exception\TenancyCode;
 *
 * $code = TenancyCode::from(9202);
 *
 * assert($code === TenancyCode::TenantNotFound);
 * assert(TenancyCode::prefix() . '_' . $code->value === 'TN_9202');
 * ```
 *
 * References: ADR-008; kariricode/exception CODE-BLOCKS.md.
 *
 * @api
 */
enum TenancyCode: int implements ErrorCode
{
    case InvalidTenantId = 9200;
    case TenantNotResolved = 9201;
    case TenantNotFound = 9202;
    case TenantNotActive = 9203;
    case NoTenantBound = 9210;
    case HookActivationFailed = 9211;
    case HookDeactivationFailed = 9212;
    case TenantHeldByTransaction = 9213;
    case UnsupportedSubject = 9220;
    case IllegalCacheKey = 9221;
    case InvalidSchemaName = 9222;
    case InvalidCachePrefix = 9223;
    case LoaderContextMismatch = 9231;
    case InvalidOption = 9240;
    case InvalidBinding = 9241;
    case BootBeforeRegister = 9242;

    #[\Override]
    public static function prefix(): string
    {
        return 'TN';
    }

    #[\Override]
    public static function block(): CodeBlock
    {
        return new CodeBlock(9200, 9299);
    }
}
