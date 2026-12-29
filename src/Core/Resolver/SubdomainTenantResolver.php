<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Core\Resolver;

use KaririCode\Tenancy\Contract\TenantResolver;
use KaririCode\Tenancy\Enum\ResolutionStrategy;
use KaririCode\Tenancy\Exception\ConfigurationException;
use KaririCode\Tenancy\ValueObject\ResolutionResult;
use Psr\Http\Message\ServerRequestInterface;

// ── Resolver: SubdomainTenantResolver ────────────────────────────────
// Reads the tenant identifier from the first label of the host.
// ─────────────────────────────────────────────────────────────────────

/**
 * Takes the raw tenant identifier from the first label of the host,
 * provided the host has more labels than the base domain: with the
 * default of two, `acme.example.com` yields `acme` and `example.com`
 * nothing; use three for `*.example.com.br`. A trailing dot (a fully
 * qualified name) does not count as a label. An IP address, with or
 * without that dot, and a host whose first label is empty never yield a
 * tenant. The label is a slug, so it needs an identifier mapper, which
 * also decides whether labels such as `www` are tenants (ADR-004).
 *
 * Preconditions: the base domain has 1 or more labels, or the constructor
 * throws ConfigurationException (9240).
 *
 * Thread-safety: immutable and shared.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Factory\HttpFactory;
 * use KaririCode\Tenancy\Core\Resolver\SubdomainTenantResolver;
 *
 * $factory = new HttpFactory();
 * $resolver = new SubdomainTenantResolver(3);
 * $tenant = $factory->createServerRequest('GET', 'https://acme.example.com.br/');
 * $apex = $factory->createServerRequest('GET', 'https://example.com.br/');
 *
 * assert($resolver->resolve($tenant)->rawTenantId === 'acme');
 * assert(!$resolver->resolve($apex)->resolved);
 * ```
 *
 * References: ADR-002; ADR-004; RFC 1034 §3.1.
 *
 * @api
 */
final readonly class SubdomainTenantResolver implements TenantResolver
{
    /** @throws ConfigurationException 9240 for fewer than 1 base label */
    public function __construct(private int $baseDomainParts = 2)
    {
        if ($baseDomainParts < 1) {
            throw ConfigurationException::subdomainBasePartsBelowOne();
        }
    }

    #[\Override]
    public function resolve(ServerRequestInterface $request): ResolutionResult
    {
        // PSR-7 getHost() is lower-case, has no port and keeps the brackets of an IPv6 literal.
        $host = trim(rtrim($request->getUri()->getHost(), '.'), '[]');
        $labels = explode('.', $host);

        return match (true) {
            $host === '' => ResolutionResult::unresolved(ResolutionStrategy::Subdomain, 'no host'),
            filter_var($host, FILTER_VALIDATE_IP) !== false => ResolutionResult::unresolved(ResolutionStrategy::Subdomain, 'host is an IP address'),
            count($labels) <= $this->baseDomainParts => ResolutionResult::unresolved(ResolutionStrategy::Subdomain, "host has no label before the {$this->baseDomainParts} of the base domain"),
            $labels[0] === '' => ResolutionResult::unresolved(ResolutionStrategy::Subdomain, 'host starts with an empty label'),
            default => ResolutionResult::found(rawTenantId: $labels[0], strategy: ResolutionStrategy::Subdomain, trace: 'host label 1'),
        };
    }

    #[\Override]
    public function name(): string
    {
        return 'subdomain';
    }
}
