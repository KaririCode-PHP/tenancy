<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Exception;

use KaririCode\Exception\RuntimeException;
use KaririCode\Tenancy\ValueObject\TenantId;

// ── Exception: TenantLoaderException ─────────────────────────────────
// The loader broke its contract (9231).
// ─────────────────────────────────────────────────────────────────────

/**
 * Reports a TenantLoader that returned the context of another tenant than
 * the one it was asked for. ResolveTenant refuses to bind it: a loader bug
 * must never put a request in the wrong tenant.
 *
 * Preconditions: built only through the named constructor.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     throw TenantLoaderException::contextMismatch(resolved: $id, loaded: $context->id);
 *
 * References: ADR-008; SPEC-001 §5.
 *
 * @api
 */
final class TenantLoaderException extends RuntimeException implements TenancyException
{
    public static function contextMismatch(TenantId $resolved, TenantId $loaded): self
    {
        return new self(TenancyCode::LoaderContextMismatch, 'The tenant loader returned the context of ' . self::quote($loaded->value) . ' for tenant ' . self::quote($resolved->value) . '; nothing was bound.');
    }
}
