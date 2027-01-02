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
use KaririCode\Tenancy\Exception\TenantHeldByTransactionException;
use KaririCode\Tenancy\Exception\TenantLifecycleException;
use KaririCode\Tenancy\Exception\TenantLoaderException;
use KaririCode\Tenancy\Exception\TenantNotActiveException;
use KaririCode\Tenancy\Exception\TenantNotFoundException;
use KaririCode\Tenancy\Exception\TenantResolutionException;
use KaririCode\Tenancy\Exception\UnsupportedSubjectException;
use KaririCode\Tenancy\Core\Scope\CacheScope;
use KaririCode\Tenancy\Tests\Support\Tenants;
use PHPUnit\Framework\Attributes\DataProvider;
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
        self::assertFailure($unresolved, TenancyCode::TenantNotResolved, Protocol::class, '[TN_9201] No resolver identified a tenant.');
        self::assertSame('[header(X-Tenant-ID)] header X-Tenant-ID absent', $unresolved->trace);
        self::assertNull($invalid->trace);
    }

    #[Test]
    public function anUnknownTenantIsNotFound(): void
    {
        self::assertFailure(TenantNotFoundException::forId(Tenants::id()), TenancyCode::TenantNotFound, NotFound::class, '[TN_9202] No tenant has the id ' . self::ACME . '.');
        self::assertFailure(TenantNotFoundException::forIdentifier(ResolutionStrategy::Subdomain), TenancyCode::TenantNotFound, NotFound::class, '[TN_9202] No tenant matches the subdomain identifier of the request.');
        self::assertSame([Tenants::ACME, null], [TenantNotFoundException::forId(Tenants::id())->tenantId?->value, TenantNotFoundException::forId(Tenants::id())->strategy]);
        self::assertSame([null, ResolutionStrategy::Subdomain], [TenantNotFoundException::forIdentifier(ResolutionStrategy::Subdomain)->tenantId, TenantNotFoundException::forIdentifier(ResolutionStrategy::Subdomain)->strategy]);
    }

    /** ADR-012: the caller may not use the tenant now; Validation stays until 6.0.0 (ADR-013). */
    #[Test]
    public function aTenantThatMayNotBeServedIsPermissionDenied(): void
    {
        $failure = TenantNotActiveException::forTenant(Tenants::id(), TenantStatus::Suspended);

        self::assertFailure($failure, TenancyCode::TenantNotActive, Validation::class, '[TN_9203] Tenant ' . self::ACME . ' cannot process requests: its status is suspended.');
        self::assertTrue((new \ReflectionClass($failure))->implementsInterface(PermissionDenied::class));
        self::assertSame(Category::PermissionDenied, Category::of($failure));
        self::assertSame([Tenants::ACME, TenantStatus::Suspended], [$failure->tenantId?->value, $failure->status]);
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
        self::assertSame([Tenants::ACME, Tenants::ACME, null], [$activation->tenantId?->value, $deactivation->tenantId?->value, TenantLifecycleException::noTenantBound()->tenantId]);
    }

    #[Test]
    public function aTenantHeldByATransactionIsARuntimeFailure(): void
    {
        $failure = TenantHeldByTransactionException::onRelease(Tenants::id());

        self::assertFailure($failure, TenancyCode::TenantHeldByTransaction, Runtime::class, '[TN_9213] Tenant ' . self::ACME . ' was released inside a transaction that began after it was bound: a rollback gives the tenant back to the session. End the transaction first.');
        self::assertSame(Tenants::ACME, $failure->tenantId->value);
    }

    #[Test]
    public function badIsolationDataAndBadSubjectsFailValidation(): void
    {
        $subject = UnsupportedSubjectException::forScope(CacheScope::class, 'int');
        $key = InvalidCacheKeyException::illegalKey('float');

        self::assertFailure($subject, TenancyCode::UnsupportedSubject, Validation::class, '[TN_9220] ' . CacheScope::class . ' cannot apply to a subject of type int.');
        self::assertSame([CacheScope::class, 'int'], [$subject->scope, $subject->givenType]);
        self::assertFailure($key, TenancyCode::IllegalCacheKey, Validation::class, '[TN_9221] A PSR-16 key is a string or an integer; float given.');
        self::assertSame('float', $key->givenType);

        foreach ([
            [InvalidTenantContextException::schemaNameEmpty(Tenants::id()), TenancyCode::InvalidSchemaName, 'The schema name of tenant ' . self::ACME . ' must not be empty.'],
            [InvalidTenantContextException::schemaNameWithNulByte(Tenants::id()), TenancyCode::InvalidSchemaName, 'The schema name of tenant ' . self::ACME . ' must not contain a NUL byte.'],
            [InvalidTenantContextException::schemaNameTooLong(Tenants::id()), TenancyCode::InvalidSchemaName, 'The schema name of tenant ' . self::ACME . ' is longer than the 63 bytes PostgreSQL keeps of an identifier.'],
            [InvalidTenantContextException::schemaNameOfTheAccount(Tenants::id()), TenancyCode::InvalidSchemaName, 'The schema name of tenant ' . self::ACME . ' must not be "$user", which PostgreSQL reads as the schema named after the account.'],
            [InvalidTenantContextException::invalidCachePrefix(Tenants::id()), TenancyCode::InvalidCachePrefix, 'The cache prefix of tenant ' . self::ACME . ' must be one or more of A-Z, a-z, 0-9, _, . and -.'],
        ] as [$error, $code, $message]) {
            self::assertFailure($error, $code, Validation::class, "[TN_{$code->value}] {$message}");
            self::assertSame(Tenants::ACME, $error->tenantId?->value);
        }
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

    /** @return iterable<string, array{\Closure(): ConfigurationException, ?string, string}> */
    public static function setupRules(): iterable
    {
        yield 'optionUnknown' => [static fn(): ConfigurationException => ConfigurationException::optionUnknown('stratgy', ['strategy', 'header']), 'stratgy', 'The tenancy option "stratgy" is not a tenancy option; the options are strategy, header.'];
        yield 'strategyUnknown' => [static fn(): ConfigurationException => ConfigurationException::strategyUnknown(), 'strategy', 'The tenancy option "strategy" must be one of schema_search_path, rls_parameter, query_condition.'];
        yield 'resolversNotAList' => [static fn(): ConfigurationException => ConfigurationException::resolversNotAList(), 'resolvers', 'The tenancy option "resolvers" must be a list of resolver names: ' . implode(', ', array_column(ResolutionStrategy::cases(), 'value')) . '.'];
        yield 'optionNotAString' => [static fn(): ConfigurationException => ConfigurationException::optionNotAString('header'), 'header', 'The tenancy option "header" must be a string.'];
        yield 'optionNotAnInteger' => [static fn(): ConfigurationException => ConfigurationException::optionNotAnInteger('path_segment'), 'path_segment', 'The tenancy option "path_segment" must be an integer.'];
        yield 'hooksNotAListOfIds' => [static fn(): ConfigurationException => ConfigurationException::hooksNotAListOfIds(), 'hooks', 'The tenancy option "hooks" must be a list of container ids.'];
        yield 'headerNameEmpty' => [static fn(): ConfigurationException => ConfigurationException::headerNameEmpty(), 'header', 'The tenancy option "header" must not be empty.'];
        yield 'jwtClaimEmpty' => [static fn(): ConfigurationException => ConfigurationException::jwtClaimEmpty(), 'jwt_claim', 'The tenancy option "jwt_claim" must not be empty.'];
        yield 'subdomainBasePartsBelowOne' => [static fn(): ConfigurationException => ConfigurationException::subdomainBasePartsBelowOne(), 'subdomain_base_parts', 'The tenancy option "subdomain_base_parts" must be 1 or more.'];
        yield 'pathSegmentBelowOne' => [static fn(): ConfigurationException => ConfigurationException::pathSegmentBelowOne(), 'path_segment', 'The tenancy option "path_segment" must be 1 or more.'];
        yield 'pathSegmentBelowTwo' => [static fn(): ConfigurationException => ConfigurationException::pathSegmentBelowTwo(), 'path_segment', 'The tenancy option "path_segment" must be 2 or more when a path prefix is required.'];
        yield 'pathPrefixEmpty' => [static fn(): ConfigurationException => ConfigurationException::pathPrefixEmpty(), 'path_prefix', 'The tenancy option "path_prefix" must not be empty; null disables the prefix check.'];
        yield 'resolverChainEmpty' => [static fn(): ConfigurationException => ConfigurationException::resolverChainEmpty(), 'resolvers', 'The tenancy option "resolvers" must name at least one resolver.'];
        yield 'rlsParameterMalformed' => [static fn(): ConfigurationException => ConfigurationException::rlsParameterMalformed(), 'rls_parameter', 'The tenancy option "rls_parameter" must be two SQL identifiers joined by a dot, such as app.tenant_id.'];
        yield 'cacheSeparatorInvalid' => [static fn(): ConfigurationException => ConfigurationException::cacheSeparatorInvalid(), 'cache separator', 'The tenancy option "cache separator" must be one or more of A-Z, a-z, 0-9, _, . and -.'];
    }

    /** @param \Closure(): ConfigurationException $build */
    #[Test]
    #[DataProvider('setupRules')]
    public function eachSetupRuleNamesItsOption(\Closure $build, ?string $option, string $message): void
    {
        $error = $build();

        self::assertFailure($error, TenancyCode::InvalidOption, Configuration::class, "[TN_9240] {$message}");
        self::assertSame($option, $error->option);
        self::assertNull($error->serviceId);
    }

    #[Test]
    public function aBindingRuleNamesTheEntryAndTheTypes(): void
    {
        $missing = ConfigurationException::bindingMissing(id: 'cache', expectedType: 'Psr\SimpleCache\CacheInterface');
        $other = ConfigurationException::bindingOfAnotherType(id: 'cache', expectedType: 'Psr\SimpleCache\CacheInterface', givenType: 'array');

        self::assertFailure($missing, TenancyCode::InvalidBinding, Configuration::class, '[TN_9241] The container entry "cache" must be Psr\SimpleCache\CacheInterface; it is not bound.');
        self::assertSame(['cache', 'Psr\SimpleCache\CacheInterface', null, null], [$missing->serviceId, $missing->expectedType, $missing->givenType, $missing->option]);
        self::assertFailure($other, TenancyCode::InvalidBinding, Configuration::class, '[TN_9241] The container entry "cache" must be Psr\SimpleCache\CacheInterface; it is array.');
        self::assertSame(['cache', 'Psr\SimpleCache\CacheInterface', 'array'], [$other->serviceId, $other->expectedType, $other->givenType]);
        self::assertFailure(ConfigurationException::bootBeforeRegister(), TenancyCode::BootBeforeRegister, Configuration::class, '[TN_9242] TenancyServiceProvider::boot() ran before register().');
    }

    #[Test]
    public function aLoaderMismatchCarriesBothTenants(): void
    {
        $mismatch = TenantLoaderException::contextMismatch(resolved: Tenants::id(), loaded: Tenants::id(Tenants::GLOBEX));

        self::assertSame([Tenants::ACME, Tenants::GLOBEX], [$mismatch->resolvedId?->value, $mismatch->loadedId?->value]);
    }

    #[Test]
    public function messagesNeutraliseControlCharactersInIdentifiers(): void
    {
        $error = ConfigurationException::optionUnknown("stra\ntegy", ['strategy']);

        self::assertSame('[TN_9240] The tenancy option "stra\\ntegy" is not a tenancy option; the options are strategy.', $error->getMessage());
    }

    #[Test]
    public function theConstructorsThatTakeATextAreDeprecatedAndKeepTheir50Behaviour(): void
    {
        foreach ([[ConfigurationException::class, 'invalidOption'], [ConfigurationException::class, 'invalidBinding'], [InvalidTenantContextException::class, 'invalidSchemaName']] as [$class, $method]) {
            self::assertMatchesRegularExpression('/@deprecated 5\.1\.0 Removed in 6\.0\.0/', (string) new \ReflectionMethod($class, $method)->getDocComment(), $method);
        }

        foreach ([ConfigurationException::class, InvalidCacheKeyException::class, InvalidTenantContextException::class, TenantLifecycleException::class, TenantLoaderException::class, TenantNotActiveException::class, TenantNotFoundException::class, TenantResolutionException::class, UnsupportedSubjectException::class] as $class) {
            self::assertMatchesRegularExpression('/@deprecated 5\.1\.0 Private in 6\.0\.0/', (string) new \ReflectionMethod($class, '__construct')->getDocComment(), $class);
        }

        self::assertSame('[TN_9240] The tenancy option "strategy" must be a string.', ConfigurationException::invalidOption('strategy', 'must be a string')->getMessage());
        self::assertSame('[TN_9241] The container entry "cache" must be Psr\SimpleCache\CacheInterface; it is array.', ConfigurationException::invalidBinding(id: 'cache', expected: 'Psr\SimpleCache\CacheInterface', actual: 'array')->getMessage());
        self::assertSame('[TN_9222] The schema name of tenant ' . self::ACME . ' must not be empty.', InvalidTenantContextException::invalidSchemaName(Tenants::id(), 'must not be empty')->getMessage());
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
