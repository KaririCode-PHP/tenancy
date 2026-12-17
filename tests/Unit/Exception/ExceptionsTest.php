<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Unit\Exception;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\NotFound;
use KaririCode\Contract\Exception\PermissionDenied;
use KaririCode\Contract\Exception\Protocol;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Validation;
use KaririCode\Exception\Category;
use KaririCode\Exception\ErrorCodeTable;
use KaririCode\Tenancy\Enum\ResolutionStrategy;
use KaririCode\Tenancy\Enum\TenantStatus;
use KaririCode\Tenancy\Exception\ConfigurationException;
use KaririCode\Tenancy\Exception\InvalidCacheKeyException;
use KaririCode\Tenancy\Exception\InvalidTenantContextException;
use KaririCode\Tenancy\Exception\TenancyCode;
use KaririCode\Tenancy\Exception\TenancyException;
use KaririCode\Tenancy\Exception\TenantLifecycleException;
use KaririCode\Tenancy\Exception\TenantLoaderException;
use KaririCode\Tenancy\Exception\TenantNotActiveException;
use KaririCode\Tenancy\Exception\TenantNotFoundException;
use KaririCode\Tenancy\Exception\TenantResolutionException;
use KaririCode\Tenancy\Exception\UnsupportedSubjectException;
use KaririCode\Tenancy\Core\Scope\CacheScope;
use KaririCode\Tenancy\Tests\Support\Tenants;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\SimpleCache\InvalidArgumentException;
use RuntimeException;
use Throwable;

final class ExceptionsTest extends TestCase
{
    private const string ACME = '"' . Tenants::ACME . '"';

    #[Test]
    public function aRequestThatNamesNoTenantIsAProtocolFailure(): void
    {
        $invalid = TenantResolutionException::invalidTenantId();
        $unresolved = TenantResolutionException::notResolved('[header(X-Tenant-ID)] header X-Tenant-ID absent');

        self::assertFailure($invalid, TenancyCode::InvalidTenantId, Protocol::class, '[TN_9200] The tenant identifier is not a canonical UUID (8-4-4-4-12 hexadecimal digits).');
        self::assertFailure($unresolved, TenancyCode::TenantNotResolved, Protocol::class, '[TN_9201] No resolver identified a tenant: [header(X-Tenant-ID)] header X-Tenant-ID absent');
    }

    #[Test]
    public function anUnknownTenantIsNotFound(): void
    {
        self::assertFailure(TenantNotFoundException::forId(Tenants::id()), TenancyCode::TenantNotFound, NotFound::class, '[TN_9202] No tenant has the id ' . self::ACME . '.');
        self::assertFailure(TenantNotFoundException::forIdentifier(ResolutionStrategy::Subdomain), TenancyCode::TenantNotFound, NotFound::class, '[TN_9202] No tenant matches the subdomain identifier of the request.');
    }

    /** ADR-012: the caller may not use the tenant now; Validation stays until 5.0.0. */
    #[Test]
    public function aTenantThatMayNotBeServedIsPermissionDenied(): void
    {
        $failure = TenantNotActiveException::forTenant(Tenants::id(), TenantStatus::Suspended);

        self::assertFailure($failure, TenancyCode::TenantNotActive, Validation::class, '[TN_9203] Tenant ' . self::ACME . ' cannot process requests: its status is suspended.');
        self::assertTrue((new \ReflectionClass($failure))->implementsInterface(PermissionDenied::class));
        self::assertSame(Category::PermissionDenied, Category::of($failure));
    }

    #[Test]
    public function registryFailuresAreRuntimeFailuresThatKeepEveryUnderlyingFailure(): void
    {
        $first = new RuntimeException('first');
        $second = new RuntimeException('second');
        $activation = TenantLifecycleException::activationFailed(Tenants::id(), [$first, $second]);
        $deactivation = TenantLifecycleException::deactivationFailed(Tenants::id(), [$second]);

        self::assertFailure(TenantLifecycleException::noTenantBound(), TenancyCode::NoTenantBound, Runtime::class, '[TN_9210] No tenant is bound: tenant-scoped code ran before TenantMiddleware or TenantRegistry::set().');
        self::assertFailure($activation, TenancyCode::HookActivationFailed, Runtime::class, '[TN_9211] A lifecycle hook failed while tenant ' . self::ACME . ' was activated; the hooks already activated were deactivated and no tenant is bound.');
        self::assertFailure($deactivation, TenancyCode::HookDeactivationFailed, Runtime::class, '[TN_9212] Lifecycle hooks failed while tenant ' . self::ACME . ' was released; no tenant is bound, but the resources those hooks manage may keep its state: recycle the worker.');
        self::assertSame([$first, $second], $activation->failures);
        self::assertSame($first, $activation->getPrevious());
        self::assertSame([$second], $deactivation->failures);
        self::assertSame($second, $deactivation->getPrevious());
        self::assertSame([], TenantLifecycleException::noTenantBound()->failures);
    }

    #[Test]
    public function badIsolationDataAndBadSubjectsFailValidation(): void
    {
        self::assertFailure(UnsupportedSubjectException::forScope(CacheScope::class, 'int'), TenancyCode::UnsupportedSubject, Validation::class, '[TN_9220] ' . CacheScope::class . ' cannot apply to a subject of type int.');
        self::assertFailure(InvalidCacheKeyException::illegalKey('float'), TenancyCode::IllegalCacheKey, Validation::class, '[TN_9221] A PSR-16 key is a string or an integer; float given.');
        self::assertFailure(InvalidTenantContextException::invalidSchemaName(Tenants::id(), 'must not be empty'), TenancyCode::InvalidSchemaName, Validation::class, '[TN_9222] The schema name of tenant ' . self::ACME . ' must not be empty.');
        self::assertFailure(InvalidTenantContextException::invalidCachePrefix(Tenants::id()), TenancyCode::InvalidCachePrefix, Validation::class, '[TN_9223] The cache prefix of tenant ' . self::ACME . ' must be one or more of A-Z, a-z, 0-9, _, . and -.');
    }

    #[Test]
    public function anIllegalCacheKeyIsThePsr16InvalidArgumentException(): void
    {
        self::assertTrue((new \ReflectionClass(InvalidCacheKeyException::class))->implementsInterface(InvalidArgumentException::class));
    }

    #[Test]
    public function aLoaderThatReturnsAnotherTenantIsARuntimeFailure(): void
    {
        self::assertFailure(
            TenantLoaderException::contextMismatch(resolved: Tenants::id(), loaded: Tenants::id(Tenants::GLOBEX)),
            TenancyCode::LoaderContextMismatch,
            Runtime::class,
            '[TN_9231] The tenant loader returned the context of "' . Tenants::GLOBEX . '" for tenant ' . self::ACME . '; nothing was bound.',
        );
    }

    #[Test]
    public function setupMistakesAreConfigurationFailures(): void
    {
        self::assertFailure(ConfigurationException::invalidOption('strategy', 'must be a string'), TenancyCode::InvalidOption, Configuration::class, '[TN_9240] The tenancy option "strategy" must be a string.');
        self::assertFailure(ConfigurationException::invalidBinding(id: 'cache', expected: 'Psr\SimpleCache\CacheInterface', actual: 'array'), TenancyCode::InvalidBinding, Configuration::class, '[TN_9241] The container entry "cache" must be Psr\SimpleCache\CacheInterface; it is array.');
        self::assertFailure(ConfigurationException::bootBeforeRegister(), TenancyCode::BootBeforeRegister, Configuration::class, '[TN_9242] TenancyServiceProvider::boot() ran before register().');
    }

    #[Test]
    public function messagesNeutraliseControlCharactersInIdentifiers(): void
    {
        $error = ConfigurationException::invalidOption("stra\ntegy", 'is not a tenancy option');

        self::assertSame('[TN_9240] The tenancy option "stra\ntegy" is not a tenancy option.', $error->getMessage());
    }

    #[Test]
    public function everyCodeSitsInsideTheTnBlock(): void
    {
        $table = new ErrorCodeTable(TenancyCode::class);

        self::assertSame('TN', $table->prefix);
        self::assertSame([9200, 9299], [$table->block->first, $table->block->last]);
        self::assertSame([9200, 9299], [TenancyCode::block()->first, TenancyCode::block()->last]);
    }

    /** @param class-string $family */
    private static function assertFailure(Throwable $error, TenancyCode $code, string $family, string $message): void
    {
        self::assertInstanceOf(TenancyException::class, $error);
        self::assertSame($code, $error->errorCode);
        self::assertSame($code->value, $error->getCode());
        self::assertInstanceOf($family, $error);
        self::assertSame($message, $error->getMessage());
    }
}
