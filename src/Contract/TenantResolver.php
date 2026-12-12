<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Contract;

use KaririCode\Tenancy\ValueObject\ResolutionResult;
use Psr\Http\Message\ServerRequestInterface;

// ── Contract: TenantResolver ─────────────────────────────────────────
// Finds the raw tenant identifier in one part of a request.
// ─────────────────────────────────────────────────────────────────────

/**
 * The port of a strategy that reads one part of a request (a header, a
 * bearer token claim, the host, the path) for a raw tenant identifier.
 * ChainTenantResolver asks each resolver in turn; an unresolved result
 * means this strategy has no claim on the request, and the chain moves
 * on.
 *
 * Preconditions: resolve() never throws, so a malformed request yields
 * an unresolved result; traces and names never repeat request values.
 *
 * Thread-safety: implementations are stateless and shared by every
 * request.
 *
 * Side effects: none; resolve() only reads the request.
 *
 * Example:
 *
 *     $result = (new HeaderTenantResolver('X-Tenant-ID'))->resolve($request);
 *     if ($result->resolved) {
 *         $raw = $result->rawTenantId;
 *     }
 *
 * References: ADR-002; PSR-7.
 *
 * @see https://www.php-fig.org/psr/psr-7/
 *
 * @api
 */
interface TenantResolver
{
    public function resolve(ServerRequestInterface $request): ResolutionResult;

    /** A name for diagnostics, such as `header(X-Tenant-ID)` or `jwt(tenant_id)`. */
    public function name(): string;
}
