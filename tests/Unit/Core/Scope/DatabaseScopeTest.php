<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Unit\Core\Scope;

use KaririCode\Tenancy\Enum\TenantStatus;
use KaririCode\Tenancy\Exception\ConfigurationException;
use KaririCode\Tenancy\Exception\TenancyCode;
use KaririCode\Tenancy\Core\Scope\DatabaseIsolationStrategy;
use KaririCode\Tenancy\Core\Scope\DatabaseScope;
use KaririCode\Tenancy\Tests\Support\Tenants;
use KaririCode\Tenancy\ValueObject\TenantContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DatabaseScopeTest extends TestCase
{
    #[Test]
    public function schemaIsolationPointsTheSearchPathAtTheTenantsSchema(): void
    {
        $scope = new DatabaseScope();

        self::assertSame(DatabaseIsolationStrategy::SchemaSearchPath, $scope->strategy);
        self::assertSame('SET LOCAL search_path TO "tenant_acme"', $scope->isolationSql(Tenants::acme()));
    }

    /** @return iterable<string, array{DatabaseIsolationStrategy}> */
    public static function strategiesWithAStatement(): iterable
    {
        yield 'schema' => [DatabaseIsolationStrategy::SchemaSearchPath];
        yield 'row-level security' => [DatabaseIsolationStrategy::RlsParameter];
    }

    /** SET LOCAL ends with its transaction; a plain SET would leave the tenant on the session (ADR-014). */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('strategiesWithAStatement')]
    public function theIsolationStatementEndsWithItsTransaction(DatabaseIsolationStrategy $strategy): void
    {
        $sql = (new DatabaseScope($strategy))->isolationSql(Tenants::acme());

        self::assertIsString($sql);
        self::assertStringStartsWith('SET LOCAL ', $sql);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aQuoteInTheSchemaNameIsDoubledSoItCannotEndTheIdentifier(): void
    {
        $context = TenantContext::forTenant(Tenants::id(), 'Acme', TenantStatus::Active, 'acme"; DROP SCHEMA public; --');

        self::assertSame('SET LOCAL search_path TO "acme""; DROP SCHEMA public; --"', (new DatabaseScope())->isolationSql($context));
        self::assertSame('SET search_path TO "acme""; DROP SCHEMA public; --"', (new DatabaseScope())->searchPathSql($context));
    }

    #[Test]
    public function rowLevelSecuritySetsTheParameterForTheTransaction(): void
    {
        $scope = new DatabaseScope(DatabaseIsolationStrategy::RlsParameter);

        self::assertSame('app.tenant_id', $scope->rlsParameter);
        self::assertSame("SET LOCAL app.tenant_id = '" . Tenants::ACME . "'", $scope->isolationSql(Tenants::acme()));
    }

    #[Test]
    public function anotherParameterCanBeNamed(): void
    {
        $scope = new DatabaseScope(DatabaseIsolationStrategy::RlsParameter, 'my_app.current_tenant');

        self::assertSame("SET LOCAL my_app.current_tenant = '" . Tenants::ACME . "'", $scope->isolationSql(Tenants::acme()));
    }

    #[Test]
    public function queryConditionsNeedNoStatement(): void
    {
        self::assertNull((new DatabaseScope(DatabaseIsolationStrategy::QueryCondition))->isolationSql(Tenants::acme()));
    }

    #[Test]
    public function theSearchPathStatementIsAvailableWhateverTheStrategy(): void
    {
        foreach (DatabaseIsolationStrategy::cases() as $strategy) {
            self::assertSame('SET search_path TO "tenant_acme"', (new DatabaseScope($strategy))->searchPathSql(Tenants::acme()), $strategy->value);
        }
    }

    #[Test]
    public function applyReturnsTheStatementOrTheSubjectUnchanged(): void
    {
        $subject = 'SELECT * FROM invoices';

        self::assertSame('SET LOCAL search_path TO "tenant_acme"', (new DatabaseScope())->apply($subject, Tenants::acme()));
        self::assertSame($subject, (new DatabaseScope(DatabaseIsolationStrategy::QueryCondition))->apply($subject, Tenants::acme()));
    }

    /** @return iterable<string, array{string}> */
    public static function parametersThatAreNotCustomOptions(): iterable
    {
        yield 'one part, unknown or built in' => ['search_path'];
        yield 'three parts' => ['app.tenant.id'];
        yield 'empty' => [''];
        yield 'leading digit' => ['app.1tenant'];
        yield 'trailing newline' => ["app.tenant_id\n"];
        yield 'quote' => ["app.tenant_id'"];
        yield 'statement' => ['app.tenant_id = 1; DROP TABLE invoices; --'];
        yield 'space' => ['app. tenant_id'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('parametersThatAreNotCustomOptions')]
    public function aParameterThatIsNotACustomOptionIsRefused(string $parameter): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(TenancyCode::InvalidOption->value);
        $this->expectExceptionMessage('[TN_9240] The tenancy option "rls_parameter" must be two SQL identifiers joined by a dot, such as app.tenant_id.');

        new DatabaseScope(DatabaseIsolationStrategy::RlsParameter, $parameter);
    }

    #[Test]
    #[Group('fail-closed')]
    public function theParameterIsCheckedWhateverTheStrategy(): void
    {
        $this->expectException(ConfigurationException::class);

        new DatabaseScope(DatabaseIsolationStrategy::SchemaSearchPath, 'tenant');
    }
}
