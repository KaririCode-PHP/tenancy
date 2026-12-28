<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Core\Resolver;

use KaririCode\Tenancy\Contract\TenantResolver;
use KaririCode\Tenancy\Enum\ResolutionStrategy;
use KaririCode\Tenancy\Exception\ConfigurationException;
use KaririCode\Tenancy\ValueObject\ResolutionResult;
use Psr\Http\Message\ServerRequestInterface;
use stdClass;

// ── Resolver: JwtClaimTenantResolver ─────────────────────────────────
// Reads the tenant id from a claim of the bearer token.
// ─────────────────────────────────────────────────────────────────────

/**
 * Takes the raw tenant identifier from one claim of the JWT in the
 * `Authorization: Bearer` header, `tenant_id` by default. It decodes the
 * payload without verifying the signature: identifying the tenant is not
 * authenticating the caller, and the authentication layer must have
 * verified the token before this resolver runs (SPEC-001 §9.2).
 *
 * The scheme is matched without regard to case (RFC 9110 §11.1) and the
 * payload is read as strict base64url. Anything malformed (no token, a
 * payload that is not a JSON object, a claim that is absent, empty or not
 * a string or an integer) is not resolved; the resolver never throws.
 *
 * Preconditions: the claim name is not empty, or the constructor throws
 * ConfigurationException (9240).
 *
 * Thread-safety: immutable and shared.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Factory\HttpFactory;
 * use KaririCode\Tenancy\Core\Resolver\JwtClaimTenantResolver;
 *
 * // the signature must already have been verified by the authentication layer
 * $token = base64_encode('{"alg":"HS256"}') . '.' . base64_encode('{"org":"acme"}') . '.signature';
 * $token = str_replace('=', '', $token);
 * $request = (new HttpFactory())->createServerRequest('GET', 'https://api.example.com/invoices')
 *     ->withHeader('Authorization', 'Bearer ' . $token);
 *
 * $result = (new JwtClaimTenantResolver('org'))->resolve($request);
 *
 * assert($result->rawTenantId === 'acme');
 * ```
 *
 * References: ADR-002; RFC 7519 §3 and §7.2; RFC 6750 §2.1; RFC 4648 §5.
 *
 * @see https://www.rfc-editor.org/rfc/rfc7519#section-7.2
 *
 * @api
 */
final readonly class JwtClaimTenantResolver implements TenantResolver
{
    /** Three base64url segments; the third, the signature, may be empty. */
    private const string BEARER_TOKEN = '/\ABearer +([A-Za-z0-9_-]+)\.([A-Za-z0-9_-]+)\.[A-Za-z0-9_-]*\z/i';

    /** @throws ConfigurationException 9240 for an empty claim name */
    public function __construct(private string $claimName = 'tenant_id')
    {
        if ($claimName === '') {
            throw ConfigurationException::jwtClaimEmpty();
        }
    }

    #[\Override]
    public function resolve(ServerRequestInterface $request): ResolutionResult
    {
        if (preg_match(pattern: self::BEARER_TOKEN, subject: $request->getHeaderLine('Authorization'), matches: $token) !== 1) {
            return ResolutionResult::unresolved(ResolutionStrategy::JwtClaim, 'no bearer token');
        }

        $payload = self::payload($token[2]);

        if ($payload === null) {
            return ResolutionResult::unresolved(ResolutionStrategy::JwtClaim, 'token payload is not a JSON object');
        }

        $raw = self::text($payload[$this->claimName] ?? null);

        return $raw === ''
            ? ResolutionResult::unresolved(ResolutionStrategy::JwtClaim, "claim {$this->claimName} absent, empty or not a string or an integer")
            : ResolutionResult::found(rawTenantId: $raw, strategy: ResolutionStrategy::JwtClaim, trace: "claim {$this->claimName}");
    }

    #[\Override]
    public function name(): string
    {
        return "jwt({$this->claimName})";
    }

    /** @return array<mixed>|null */
    private static function payload(string $segment): ?array
    {
        $json = base64_decode(strtr(string: $segment, from: '-_', to: '+/'), true);

        return $json === false ? null : self::claims(json_decode($json));
    }

    /**
     * The claims of a JSON object; null for a list or a scalar, which RFC
     * 7519 §7.2 does not allow as a payload.
     *
     * @return array<mixed>|null
     */
    private static function claims(mixed $decoded): ?array
    {
        return $decoded instanceof stdClass ? get_object_vars($decoded) : null;
    }

    /** A string or integer claim, trimmed; '' for any other value. */
    private static function text(mixed $claim): string
    {
        return is_string($claim) || is_int($claim) ? trim((string) $claim) : '';
    }
}
