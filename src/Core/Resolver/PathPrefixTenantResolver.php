<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Core\Resolver;

use KaririCode\Tenancy\Contract\TenantResolver;
use KaririCode\Tenancy\Enum\ResolutionStrategy;
use KaririCode\Tenancy\Exception\ConfigurationException;
use KaririCode\Tenancy\ValueObject\ResolutionResult;
use Psr\Http\Message\ServerRequestInterface;

// ── Resolver: PathPrefixTenantResolver ───────────────────────────────
// Reads the tenant identifier from a segment of the request path.
// ─────────────────────────────────────────────────────────────────────

/**
 * Takes the raw tenant identifier from one segment of the path, after an
 * optional fixed segment: `/tenants/{id}/...` by default, where the path
 * splits into `''`, `tenants`, `{id}`, so the tenant is segment 2 and the
 * prefix segment 1. The segment is taken as it appears in the path,
 * percent-encoding included; a slug needs an identifier mapper (ADR-004).
 *
 * Preconditions: the segment index is 1 or more, and 2 or more when a
 * prefix is required; the prefix is null (no check) or not empty;
 * otherwise the constructor throws ConfigurationException (9240).
 *
 * Thread-safety: immutable and shared.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Factory\HttpFactory;
 * use KaririCode\Tenancy\Core\Resolver\PathPrefixTenantResolver;
 *
 * $request = (new HttpFactory())->createServerRequest('GET', '/orgs/acme/reports');
 *
 * $result = (new PathPrefixTenantResolver(2, 'orgs'))->resolve($request);
 *
 * assert($result->rawTenantId === 'acme');
 * ```
 *
 * References: ADR-002; ADR-004; RFC 3986 §3.3.
 *
 * @api
 */
final readonly class PathPrefixTenantResolver implements TenantResolver
{
    /** @throws ConfigurationException 9240 for a segment index or a prefix out of range */
    public function __construct(
        private int $segmentIndex = 2,
        private ?string $requiredPrefix = 'tenants',
    ) {
        if ($segmentIndex < 1) {
            throw ConfigurationException::pathSegmentBelowOne();
        }

        if ($requiredPrefix === '') {
            throw ConfigurationException::pathPrefixEmpty();
        }

        if ($requiredPrefix !== null && $segmentIndex < 2) {
            throw ConfigurationException::pathSegmentBelowTwo();
        }
    }

    #[\Override]
    public function resolve(ServerRequestInterface $request): ResolutionResult
    {
        $segments = explode('/', $request->getUri()->getPath());
        $prefixIndex = $this->segmentIndex - 1;

        if ($this->requiredPrefix !== null && ($segments[$prefixIndex] ?? null) !== $this->requiredPrefix) {
            return ResolutionResult::unresolved(ResolutionStrategy::PathPrefix, "no segment {$this->requiredPrefix} at index {$prefixIndex}");
        }

        $raw = $segments[$this->segmentIndex] ?? '';

        return $raw === ''
            ? ResolutionResult::unresolved(ResolutionStrategy::PathPrefix, "no segment at index {$this->segmentIndex}")
            : ResolutionResult::found(rawTenantId: $raw, strategy: ResolutionStrategy::PathPrefix, trace: "path segment {$this->segmentIndex}");
    }

    #[\Override]
    public function name(): string
    {
        return "path[{$this->segmentIndex}]";
    }
}
