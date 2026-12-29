<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Core\Resolver;

use KaririCode\Tenancy\Contract\TenantResolver;
use KaririCode\Tenancy\Enum\ResolutionStrategy;
use KaririCode\Tenancy\Exception\ConfigurationException;
use KaririCode\Tenancy\ValueObject\ResolutionResult;
use Psr\Http\Message\ServerRequestInterface;

// ── Resolver: HeaderTenantResolver ───────────────────────────────────
// Reads the tenant id from a request header.
// ─────────────────────────────────────────────────────────────────────

/**
 * Takes the raw tenant identifier from one header, `X-Tenant-ID` by
 * default. A request that carries the header more than once is ambiguous
 * (a proxy may have appended its own value after the client's), so it is
 * not resolved rather than letting the first value win.
 *
 * Preconditions: the header name is not empty, or the constructor throws
 * ConfigurationException (9240); header names are case-insensitive
 * (PSR-7).
 *
 * Thread-safety: immutable and shared.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Factory\HttpFactory;
 * use KaririCode\Tenancy\Core\Resolver\HeaderTenantResolver;
 *
 * $resolver = new HeaderTenantResolver('X-Workspace');
 * $request = (new HttpFactory())->createServerRequest('GET', 'https://api.example.com/invoices')
 *     ->withHeader('X-Workspace', 'acme');
 *
 * assert($resolver->resolve($request)->rawTenantId === 'acme');
 * assert(!$resolver->resolve($request->withAddedHeader('X-Workspace', 'globex'))->resolved);
 * ```
 *
 * References: ADR-002; RFC 9110 §5.3 (field order and combination).
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110#section-5.3
 *
 * @api
 */
final readonly class HeaderTenantResolver implements TenantResolver
{
    private string $source;

    /** @throws ConfigurationException 9240 for an empty header name */
    public function __construct(private string $headerName = 'X-Tenant-ID')
    {
        if (trim($headerName) === '') {
            throw ConfigurationException::headerNameEmpty();
        }

        $this->source = "header {$headerName}";
    }

    #[\Override]
    public function resolve(ServerRequestInterface $request): ResolutionResult
    {
        $values = $request->getHeader($this->headerName);
        $raw = trim($values[0] ?? '');

        return match (true) {
            $values === [] => ResolutionResult::unresolved(ResolutionStrategy::Header, "{$this->source} absent"),
            count($values) > 1 => ResolutionResult::unresolved(ResolutionStrategy::Header, "{$this->source} sent more than once"),
            $raw === '' => ResolutionResult::unresolved(ResolutionStrategy::Header, "{$this->source} empty"),
            default => ResolutionResult::found(rawTenantId: $raw, strategy: ResolutionStrategy::Header, trace: $this->source),
        };
    }

    #[\Override]
    public function name(): string
    {
        return "header({$this->headerName})";
    }
}
