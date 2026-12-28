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
 * ```php
 * use KaririCode\Http\Core\Factory\HttpFactory;
 * use KaririCode\Tenancy\Contract\TenantResolver;
 * use KaririCode\Tenancy\Enum\ResolutionStrategy;
 * use KaririCode\Tenancy\ValueObject\ResolutionResult;
 * use Psr\Http\Message\ServerRequestInterface;
 *
 * $resolver = new class implements TenantResolver {
 *     public function resolve(ServerRequestInterface $request): ResolutionResult
 *     {
 *         $raw = $request->getQueryParams()['tenant'] ?? '';
 *         return $raw === ''
 *             ? ResolutionResult::unresolved(ResolutionStrategy::Header, 'no tenant parameter')
 *             : ResolutionResult::found($raw, ResolutionStrategy::Header);
 *     }
 *     public function name(): string { return 'query'; }
 * };
 *
 * $request = (new HttpFactory())->createServerRequest('GET', 'https://api.example.com/invoices');
 *
 * assert($resolver->resolve($request->withQueryParams(['tenant' => 'acme']))->rawTenantId === 'acme');
 * ```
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
