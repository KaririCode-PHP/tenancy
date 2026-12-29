<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\ValueObject;

use KaririCode\Tenancy\Exception\TenantResolutionException;
use Stringable;

// ── ValueObject: TenantId ────────────────────────────────────────────
// The identifier of a tenant: a canonical UUID.
// ─────────────────────────────────────────────────────────────────────

/**
 * Carries a tenant id as a type of its own, so a method that takes a
 * TenantId cannot be given a user id or a raw header value. The id is a
 * UUID in canonical form (8-4-4-4-12 lower-case hexadecimal digits), of
 * any version and variant, the nil UUID included: tenant ids are opaque
 * here, and narrowing the version would reject ids minted upstream.
 *
 * Preconditions: fromString() trims and lower-cases its input and throws
 * TenantResolutionException (9200) for anything that is not a canonical
 * UUID; the message never repeats the input.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Tenancy\ValueObject\TenantId;
 *
 * $id = TenantId::fromString('0190A5C1-7A4E-7B2C-9D3E-4F5A6B7C8D9E');
 *
 * assert($id->value === '0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e');
 * assert($id->equals(TenantId::fromString('0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e')));
 * ```
 *
 * References: ADR-004; RFC 9562, §4 (UUID format).
 *
 * @see https://www.rfc-editor.org/rfc/rfc9562#section-4
 *
 * @api
 */
final readonly class TenantId implements Stringable
{
    private const string CANONICAL_UUID = '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/';

    private function __construct(public string $value) {}

    /** @throws TenantResolutionException 9200 when $value is not a canonical UUID */
    public static function fromString(string $value): self
    {
        if (preg_match(self::CANONICAL_UUID, $value) === 1) {
            return new self($value);
        }

        $normalized = strtolower(trim($value));

        return preg_match(self::CANONICAL_UUID, $normalized) === 1
            ? new self($normalized)
            : throw TenantResolutionException::invalidTenantId();
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    #[\Override]
    public function __toString(): string
    {
        return $this->value;
    }
}
