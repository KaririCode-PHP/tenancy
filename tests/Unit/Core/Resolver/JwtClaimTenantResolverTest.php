<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Unit\Core\Resolver;

use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Tenancy\Core\Resolver\JwtClaimTenantResolver;
use KaririCode\Tenancy\Enum\ResolutionStrategy;
use KaririCode\Tenancy\Exception\ConfigurationException;
use KaririCode\Tenancy\Exception\TenancyCode;
use KaririCode\Tenancy\Tests\Support\Tenants;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class JwtClaimTenantResolverTest extends TestCase
{
    #[Test]
    public function theTenantIdClaimCarriesTheTenant(): void
    {
        $result = (new JwtClaimTenantResolver())->resolve(self::bearer(['sub' => 'u-1', 'tenant_id' => ' ' . Tenants::ACME . ' ']));

        self::assertTrue($result->resolved);
        self::assertSame(Tenants::ACME, $result->rawTenantId);
        self::assertSame(ResolutionStrategy::JwtClaim, $result->strategy);
        self::assertSame('claim tenant_id', $result->trace);
    }

    #[Test]
    public function anotherClaimCanCarryIt(): void
    {
        self::assertSame('acme', (new JwtClaimTenantResolver('org'))->resolve(self::bearer(['org' => 'acme']))->rawTenantId);
    }

    #[Test]
    public function anIntegerClaimIsReadAsText(): void
    {
        self::assertSame('42', (new JwtClaimTenantResolver())->resolve(self::bearer(['tenant_id' => 42]))->rawTenantId);
    }

    /** RFC 9110 §11.1: the authentication scheme is case-insensitive. */
    #[Test]
    public function theSchemeIsMatchedWithoutRegardToCase(): void
    {
        $token = self::token(['tenant_id' => Tenants::ACME]);

        foreach (['bearer ', 'BEARER ', 'Bearer   '] as $scheme) {
            $request = new ServerRequest('GET', '/', ['Authorization' => $scheme . $token]);

            self::assertSame(Tenants::ACME, (new JwtClaimTenantResolver())->resolve($request)->rawTenantId, $scheme);
        }
    }

    #[Test]
    public function aTokenWithoutASignatureIsStillReadForIdentification(): void
    {
        $request = new ServerRequest('GET', '/', ['Authorization' => 'Bearer ' . self::segment(['alg' => 'none']) . '.' . self::segment(['tenant_id' => 'acme']) . '.']);

        self::assertSame('acme', (new JwtClaimTenantResolver())->resolve($request)->rawTenantId);
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function noBearerToken(): iterable
    {
        yield 'no header' => [[]];
        yield 'basic scheme' => [['Authorization' => 'Basic dXNlcjpwYXNz']];
        yield 'no space after the scheme' => [['Authorization' => 'Bearer' . self::token(['tenant_id' => 'acme'])]];
        yield 'two segments' => [['Authorization' => 'Bearer eyJhbGciOiJIUzI1NiJ9.eyJ0ZW5hbnRfaWQiOiJhY21lIn0']];
        yield 'four segments' => [['Authorization' => 'Bearer a.b.c.d']];
        yield 'not base64url' => [['Authorization' => 'Bearer a.b*c.d']];
        yield 'trailing text' => [['Authorization' => 'Bearer ' . self::token(['tenant_id' => 'acme']) . ' extra']];
    }

    /** @param array<string, string> $headers */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('noBearerToken')]
    public function aRequestWithoutABearerTokenIsNotResolved(array $headers): void
    {
        $result = (new JwtClaimTenantResolver())->resolve(new ServerRequest('GET', '/', $headers));

        self::assertFalse($result->resolved);
        self::assertSame('no bearer token', $result->trace);
    }

    #[Test]
    #[Group('fail-closed')]
    public function twoAuthorizationHeadersAreNotResolved(): void
    {
        $token = self::token(['tenant_id' => 'acme']);
        $request = (new ServerRequest('GET', '/'))->withHeader('Authorization', 'Bearer ' . $token)->withAddedHeader('Authorization', 'Bearer ' . $token);

        self::assertFalse((new JwtClaimTenantResolver())->resolve($request)->resolved);
    }

    /** @return iterable<string, array{string}> */
    public static function payloadsThatAreNotObjects(): iterable
    {
        yield 'not JSON' => [rtrim(strtr(base64_encode('tenant_id=acme'), '+/', '-_'), '=')];
        yield 'a JSON string' => [rtrim(strtr(base64_encode('"acme"'), '+/', '-_'), '=')];
        yield 'a JSON number' => [rtrim(strtr(base64_encode('42'), '+/', '-_'), '=')];
        yield 'not base64' => ['eyJ0ZW5hbnRfaWQiOiJhY21lIn0x'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('payloadsThatAreNotObjects')]
    public function aPayloadThatIsNotAJsonObjectIsNotResolved(string $payload): void
    {
        $request = new ServerRequest('GET', '/', ['Authorization' => 'Bearer eyJhbGciOiJIUzI1NiJ9.' . $payload . '.sig']);
        $result = (new JwtClaimTenantResolver())->resolve($request);

        self::assertFalse($result->resolved);
        self::assertSame('token payload is not a JSON object', $result->trace);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function claimsThatNameNoTenant(): iterable
    {
        yield 'absent' => [['sub' => 'u-1']];
        yield 'null' => [['tenant_id' => null]];
        yield 'empty' => [['tenant_id' => '  ']];
        yield 'an array' => [['tenant_id' => ['acme']]];
        yield 'an object' => [['tenant_id' => ['id' => 'acme']]];
        yield 'a float' => [['tenant_id' => 4.2]];
        yield 'a boolean' => [['tenant_id' => true]];
    }

    /** @param array<string, mixed> $claims */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('claimsThatNameNoTenant')]
    public function aClaimThatNamesNoTenantIsNotResolved(array $claims): void
    {
        $result = (new JwtClaimTenantResolver())->resolve(self::bearer($claims));

        self::assertFalse($result->resolved);
        self::assertSame('claim tenant_id absent, empty or not a string or an integer', $result->trace);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aListPayloadIsNotAnObjectWithTheClaim(): void
    {
        $request = new ServerRequest('GET', '/', ['Authorization' => 'Bearer eyJhbGciOiJIUzI1NiJ9.' . rtrim(strtr(base64_encode('["acme"]'), '+/', '-_'), '=') . '.sig']);

        self::assertFalse((new JwtClaimTenantResolver('0'))->resolve($request)->resolved);
    }

    #[Test]
    public function theNameShowsTheClaim(): void
    {
        self::assertSame('jwt(org)', (new JwtClaimTenantResolver('org'))->name());
    }

    #[Test]
    public function anEmptyClaimNameIsRefused(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(TenancyCode::InvalidOption->value);

        new JwtClaimTenantResolver('');
    }

    /** @param array<string, mixed> $claims */
    private static function bearer(array $claims): ServerRequest
    {
        return new ServerRequest('GET', '/', ['Authorization' => 'Bearer ' . self::token($claims)]);
    }

    /** @param array<string, mixed> $claims */
    private static function token(array $claims): string
    {
        return self::segment(['alg' => 'HS256', 'typ' => 'JWT']) . '.' . self::segment($claims) . '.c2lnbmF0dXJl';
    }

    /** @param array<string, mixed> $data */
    private static function segment(array $data): string
    {
        return rtrim(strtr(base64_encode(json_encode($data, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    }
}
