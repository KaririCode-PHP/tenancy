<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Enum;

// ── Enum: ResolutionStrategy ─────────────────────────────────────────
// Where in a request a resolver looks for the tenant.
// ─────────────────────────────────────────────────────────────────────

/**
 * Names the part of a request a resolver reads: a header, a claim of the
 * bearer token, the first label of the host, or a path segment. Header and
 * claim values are expected to be tenant ids; subdomain labels and path
 * slugs need an identifier mapper (ADR-004).
 *
 * ARFA 1.3 E-003: backed because the values are the resolver names of the
 * `resolvers` option and appear in resolution logs.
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
 * use KaririCode\Tenancy\Enum\ResolutionStrategy;
 *
 * $chain = ResolutionStrategy::defaultChain();
 *
 * assert($chain[0] === ResolutionStrategy::JwtClaim && count($chain) === 4);
 * assert(ResolutionStrategy::from('path_prefix') === ResolutionStrategy::PathPrefix);
 * ```
 *
 * References: ADR-002; ADR-004; SPEC-001 §2.1.
 *
 * @api
 */
enum ResolutionStrategy: string
{
    case Header = 'header';
    case Subdomain = 'subdomain';
    case JwtClaim = 'jwt_claim';
    case PathPrefix = 'path_prefix';

    /**
     * Every strategy, the bearer token's claim first: once the
     * authentication layer has verified the token, a claim is harder to
     * forge than a header. This is not the default of the `resolvers`
     * option, which is the claim and then the header (TenancyConfiguration).
     *
     * @return non-empty-list<self>
     */
    public static function defaultChain(): array
    {
        return [self::JwtClaim, self::Header, self::Subdomain, self::PathPrefix];
    }
}
