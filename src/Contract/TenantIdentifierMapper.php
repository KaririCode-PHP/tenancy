<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Contract;

use KaririCode\Tenancy\Enum\ResolutionStrategy;
use KaririCode\Tenancy\ValueObject\TenantId;

// ── Contract: TenantIdentifierMapper ─────────────────────────────────
// Translates a raw identifier such as a subdomain label into a TenantId.
// ─────────────────────────────────────────────────────────────────────

/**
 * The port that turns the raw identifier a resolver found (a subdomain
 * label, a path slug, a header value) into a tenant id. Without a mapper
 * the raw value must itself be a canonical UUID; with one, the mapper
 * decides, and labels such as `www` are tenants only if it says so. Null
 * means no tenant matches, which ResolveTenant turns into
 * TenantNotFoundException (9202).
 *
 * Preconditions: find() returns null rather than throwing for an unknown
 * identifier (Spec V4.3.3 E-036); the identifier is untrusted request
 * data, so it is looked up, never interpolated into a query.
 *
 * Thread-safety: implementations are shared by every request.
 *
 * Side effects: those of the lookup.
 *
 * Example:
 *
 *     final readonly class SlugMapper implements TenantIdentifierMapper
 *     {
 *         public function find(string $identifier, ResolutionStrategy $strategy): ?TenantId
 *         {
 *             $id = $this->slugs->idFor($identifier);
 *
 *             return $id === null ? null : TenantId::fromString($id);
 *         }
 *     }
 *
 * References: ADR-004.
 *
 * @api
 */
interface TenantIdentifierMapper
{
    public function find(string $identifier, ResolutionStrategy $strategy): ?TenantId;
}
