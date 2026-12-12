<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Contract;

use KaririCode\Tenancy\ValueObject\TenantContext;

// ── Contract: TenantScope ────────────────────────────────────────────
// Applies a tenant's isolation to one kind of resource.
// ─────────────────────────────────────────────────────────────────────

/**
 * The port of the pure logic that isolates one kind of resource for a
 * tenant: DatabaseScope gives the statement that confines a connection,
 * CacheScope prefixes a cache key, LogScope adds the tenant to a log
 * context. A scope knows how to transform a subject; a bridge knows which
 * subject to give it and where the tenant comes from (ADR-003).
 *
 * Preconditions: the subject type is the scope's own (a string key, an
 * array context); another type throws UnsupportedSubjectException (9220).
 * Each scope also offers a typed method for its subject.
 *
 * Thread-safety: implementations are immutable and shared.
 *
 * Side effects: none; an object subject is never changed in place.
 *
 * Example:
 *
 *     $key = (new CacheScope())->apply('user_42', $context); // 't_{id}.user_42'
 *
 * References: ADR-003; ARFA 1.3 P1.
 *
 * @api
 */
interface TenantScope
{
    public function apply(mixed $subject, TenantContext $context): mixed;
}
