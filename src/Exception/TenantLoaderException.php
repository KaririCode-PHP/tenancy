<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Exception;

use KaririCode\Exception\RuntimeException;
use KaririCode\Exception\ErrorCode;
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
    /** The tenant the request resolved to. */
    public private(set) ?TenantId $resolvedId = null;

    /** The tenant whose context the loader returned. */
    public private(set) ?TenantId $loadedId = null;

    /**
     * @deprecated 5.1.0 Private in 6.0.0: build it through its named constructors (Specification 4.8.1 §8.4; ADR-013).
     */
    public function __construct(ErrorCode $errorCode, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $errorCode, message: $message, previous: $previous);
    }

    public static function contextMismatch(TenantId $resolved, TenantId $loaded): self
    {
        $mismatch = new self(TenancyCode::LoaderContextMismatch, 'The tenant loader returned the context of ' . self::quote($loaded->value) . ' for tenant ' . self::quote($resolved->value) . '; nothing was bound.');
        $mismatch->resolvedId = $resolved;
        $mismatch->loadedId = $loaded;

        return $mismatch;
    }
}
