<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Unit\Core\Registry;

use ArrayObject;
use KaririCode\Tenancy\Contract\TenantLifecycleHook;
use KaririCode\Tenancy\Exception\TenancyCode;
use KaririCode\Tenancy\Exception\TenantLifecycleException;
use KaririCode\Tenancy\Core\Registry\ProcessContextStorage;
use KaririCode\Tenancy\Core\Registry\TenantRegistry;
use KaririCode\Tenancy\Tests\Support\RecordingHook;
use KaririCode\Tenancy\Tests\Support\RecordingStorage;
use KaririCode\Tenancy\Tests\Support\RefusingStorage;
use KaririCode\Tenancy\Tests\Support\Tenants;
use KaririCode\Tenancy\ValueObject\CurrentTenant;
use KaririCode\Tenancy\ValueObject\TenantContext;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class TenantRegistryTest extends TestCase
{
    /** @var ArrayObject<int, string> */
    private ArrayObject $journal;

    protected function setUp(): void
    {
        $this->journal = new ArrayObject();
    }

    // ── Binding ──────────────────────────────────────────────────────────

    #[Test]
    public function aNewRegistryHasNoTenant(): void
    {
        $registry = new TenantRegistry();

        self::assertNull($registry->currentOrNull());
        self::assertFalse($registry->hasContext());
    }

    #[Test]
    public function currentWithoutATenantThrows(): void
    {
        $this->expectException(TenantLifecycleException::class);
        $this->expectExceptionCode(TenancyCode::NoTenantBound->value);

        (new TenantRegistry())->current();
    }

    #[Test]
    public function setBindsTheTenantInTheContextStorage(): void
    {
        $storage = new ProcessContextStorage();
        $registry = new TenantRegistry($storage);

        $registry->set(Tenants::acme());

        self::assertSame(Tenants::ACME, $registry->current()->id->value);
        self::assertSame(Tenants::ACME, $registry->currentOrNull()?->id->value);
        self::assertTrue($registry->hasContext());
        self::assertSame(Tenants::ACME, $storage->find(CurrentTenant::class)?->context?->id->value);
    }

    #[Test]
    public function withoutHooksTheNextTenantTakesThePlaceOfTheLastInOneWrite(): void
    {
        $storage = new RecordingStorage();
        $registry = new TenantRegistry($storage);

        $registry->set(Tenants::acme());
        $registry->set(Tenants::globex());

        self::assertSame(Tenants::GLOBEX, $registry->current()->id->value);
        self::assertSame([Tenants::ACME, Tenants::GLOBEX], $storage->tenants);

        $registry->clear();

        self::assertNull($registry->currentOrNull());
    }

    #[Test]
    public function clearReleasesTheTenantAndLeavesOtherSlotsAlone(): void
    {
        $storage = new ProcessContextStorage();
        $other = new ArrayObject(['trace']);
        $storage->store(ArrayObject::class, $other);
        $registry = new TenantRegistry($storage);
        $registry->set(Tenants::acme());

        $registry->clear();

        self::assertNull($registry->currentOrNull());
        self::assertNotNull($storage->find(CurrentTenant::class));
        self::assertSame($other, $storage->find(ArrayObject::class));
    }

    #[Test]
    public function clearWithoutATenantDoesNothing(): void
    {
        $registry = new TenantRegistry(hooks: [new RecordingHook('db', $this->journal)]);

        $registry->clear();

        self::assertSame([], $this->journal->getArrayCopy());
    }

    // ── Hooks ────────────────────────────────────────────────────────────

    #[Test]
    public function hooksActivateInOrderAndDeactivateInReverse(): void
    {
        $registry = $this->registry(new RecordingHook('db', $this->journal), new RecordingHook('cache', $this->journal));

        $registry->set(Tenants::acme());
        $registry->clear();

        self::assertSame(['db+Acme', 'cache+Acme', 'cache-Acme', 'db-Acme'], $this->journal->getArrayCopy());
    }

    #[Test]
    public function aHookSeesTheTenantBoundWhileItActivatesAndNoneWhileItDeactivates(): void
    {
        $hook = new class implements TenantLifecycleHook {
            public ?TenantRegistry $registry = null;

            /** @var list<string> */
            public array $seen = [];

            public function onTenantActivated(TenantContext $context): void
            {
                $this->seen[] = $this->registry?->currentOrNull()->name ?? 'none';
            }

            public function onTenantDeactivated(TenantContext $previous): void
            {
                $this->seen[] = $this->registry?->currentOrNull()->name ?? 'none';
            }
        };
        $registry = new TenantRegistry(hooks: [$hook]);
        $hook->registry = $registry;

        $registry->set(Tenants::acme());
        $registry->clear();

        self::assertSame(['Acme', 'none'], $hook->seen);
    }

    #[Test]
    public function setReleasesThePreviousTenantBeforeBindingTheNext(): void
    {
        $registry = $this->registry(new RecordingHook('db', $this->journal));

        $registry->set(Tenants::acme());
        $registry->set(Tenants::globex());

        self::assertSame(['db+Acme', 'db-Acme', 'db+Globex'], $this->journal->getArrayCopy());
        self::assertSame('Globex', $registry->current()->name);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aFailedActivationRollsBackAndBindsNothing(): void
    {
        $registry = $this->registry(
            new RecordingHook('db', $this->journal),
            new RecordingHook('cache', $this->journal),
            new RecordingHook('search', $this->journal, failOnActivation: true),
            new RecordingHook('mail', $this->journal),
        );

        try {
            $registry->set(Tenants::acme());
            self::fail('no exception');
        } catch (TenantLifecycleException $error) {
            self::assertSame(TenancyCode::HookActivationFailed, $error->errorCode);
            self::assertCount(1, $error->failures);
            self::assertSame('search failed to activate', $error->failures[0]->getMessage());
        }

        self::assertSame(['db+Acme', 'cache+Acme', 'search+Acme', 'cache-Acme', 'db-Acme'], $this->journal->getArrayCopy());
        self::assertNull($registry->currentOrNull());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aFailedRollbackIsReportedWithTheActivationFailure(): void
    {
        $registry = $this->registry(
            new RecordingHook('db', $this->journal, failOnDeactivation: true),
            new RecordingHook('cache', $this->journal, failOnActivation: true),
        );

        try {
            $registry->set(Tenants::acme());
            self::fail('no exception');
        } catch (TenantLifecycleException $error) {
            self::assertSame(
                ['cache failed to activate', 'db failed to deactivate'],
                array_map(static fn(\Throwable $failure): string => $failure->getMessage(), $error->failures),
            );
        }

        self::assertNull($registry->currentOrNull());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRegistryWhoseActivationFailedHasNothingToReleaseLater(): void
    {
        $registry = $this->registry(new RecordingHook('db', $this->journal, failOnActivation: true));

        try {
            $registry->set(Tenants::acme());
        } catch (TenantLifecycleException) {
        }

        $registry->clear();

        self::assertSame(['db+Acme'], $this->journal->getArrayCopy());
    }

    #[Test]
    #[Group('fail-closed')]
    public function everyHookDeactivatesEvenWhenSomeFail(): void
    {
        $registry = $this->registry(
            new RecordingHook('db', $this->journal, failOnDeactivation: true),
            new RecordingHook('cache', $this->journal),
            new RecordingHook('search', $this->journal, failOnDeactivation: true),
        );
        $registry->set(Tenants::acme());

        try {
            $registry->clear();
            self::fail('no exception');
        } catch (TenantLifecycleException $error) {
            self::assertSame(TenancyCode::HookDeactivationFailed, $error->errorCode);
            self::assertSame(
                ['search failed to deactivate', 'db failed to deactivate'],
                array_map(static fn(\Throwable $failure): string => $failure->getMessage(), $error->failures),
            );
        }

        self::assertSame(['db+Acme', 'cache+Acme', 'search+Acme', 'search-Acme', 'cache-Acme', 'db-Acme'], $this->journal->getArrayCopy());
        self::assertNull($registry->currentOrNull());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aFailedReleaseOfThePreviousTenantBindsNoNewOne(): void
    {
        $registry = $this->registry(new RecordingHook('db', $this->journal, failOnDeactivation: true));
        $registry->set(Tenants::acme());

        try {
            $registry->set(Tenants::globex());
            self::fail('no exception');
        } catch (TenantLifecycleException $error) {
            self::assertSame(TenancyCode::HookDeactivationFailed, $error->errorCode);
        }

        self::assertNull($registry->currentOrNull());
        self::assertSame(['db+Acme', 'db-Acme'], $this->journal->getArrayCopy());
    }

    /**
     * A queue clears the ContextStorage between jobs, a runtime after a
     * request: the binding goes, but the hooks were activated on
     * process-wide resources and must still be deactivated (ADR-009).
     */
    #[Test]
    #[Group('fail-closed')]
    public function hooksAreDeactivatedEvenAfterTheStorageWasClearedFromOutside(): void
    {
        $storage = new ProcessContextStorage();
        $registry = new TenantRegistry($storage, [new RecordingHook('db', $this->journal)]);
        $registry->set(Tenants::acme());

        $storage->clear();

        self::assertNull($registry->currentOrNull());

        $registry->clear();

        self::assertSame(['db+Acme', 'db-Acme'], $this->journal->getArrayCopy());
    }

    #[Test]
    #[Group('fail-closed')]
    public function theNextTenantReleasesHooksStrandedByAClearedStorage(): void
    {
        $storage = new ProcessContextStorage();
        $registry = new TenantRegistry($storage, [new RecordingHook('db', $this->journal)]);
        $registry->set(Tenants::acme());
        $storage->clear();

        $registry->set(Tenants::globex());

        self::assertSame(['db+Acme', 'db-Acme', 'db+Globex'], $this->journal->getArrayCopy());
    }

    // ── A storage that fails ─────────────────────────────────────────────

    /** @return iterable<string, array{bool}> */
    public static function withAndWithoutAHook(): iterable
    {
        yield 'without hooks' => [false];
        yield 'with a hook' => [true];
    }

    /** The caller asked for another tenant, so the one before must not stay bound. */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('withAndWithoutAHook')]
    public function aStorageThatFailsToBindTheNextTenantLeavesNoneBound(bool $hooked): void
    {
        $storage = new RefusingStorage();
        $registry = new TenantRegistry($storage, $hooked ? [new RecordingHook('db', $this->journal)] : []);
        $registry->set(Tenants::acme());
        $storage->refused = Tenants::GLOBEX;

        try {
            $registry->set(Tenants::globex());
            self::fail('no exception');
        } catch (RuntimeException $failure) {
            self::assertSame('the storage failed', $failure->getMessage());
        }

        self::assertNull($registry->currentOrNull());
    }

    /** The hooks hold the tenant until a release reaches the storage, so the next one still deactivates them. */
    #[Test]
    #[Group('fail-closed')]
    public function aStorageThatFailsOnReleaseDoesNotLoseTheTenantOfTheHooks(): void
    {
        $storage = new RefusingStorage();
        $registry = new TenantRegistry($storage, [new RecordingHook('db', $this->journal)]);
        $registry->set(Tenants::acme());
        $storage->releaseFails = true;

        try {
            $registry->clear();
            self::fail('no exception');
        } catch (RuntimeException $failure) {
            self::assertSame('the storage failed', $failure->getMessage());
        }

        $storage->releaseFails = false;
        $registry->clear();

        self::assertNull($registry->currentOrNull());
        self::assertSame(['db+Acme', 'db-Acme'], $this->journal->getArrayCopy());
    }

    /** The tenant of the work must not stay bound when the one before cannot be bound again. */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('withAndWithoutAHook')]
    public function runLeavesNoTenantWhenTheStorageFailsToBindTheOneBefore(bool $hooked): void
    {
        $storage = new RefusingStorage();
        $registry = new TenantRegistry($storage, $hooked ? [new RecordingHook('db', $this->journal)] : []);
        $registry->set(Tenants::acme());

        try {
            $registry->run(Tenants::globex(), static function () use ($storage): void {
                $storage->refused = Tenants::ACME;
            });
            self::fail('no exception');
        } catch (RuntimeException $failure) {
            self::assertSame('the storage failed', $failure->getMessage());
        }

        self::assertNull($registry->currentOrNull());
    }

    // ── run() ────────────────────────────────────────────────────────────

    #[Test]
    #[Group('fail-closed')]
    public function runRestoresTheOuterTenantIfTheInnerActivationFails(): void
    {
        $hook = new class implements TenantLifecycleHook {
            public function onTenantActivated(TenantContext $context): void
            {
                if ($context->name === 'Globex') {
                    throw new RuntimeException('activation refused');
                }
            }

            public function onTenantDeactivated(TenantContext $previous): void {}
        };
        $registry = new TenantRegistry(hooks: [new RecordingHook('db', $this->journal), $hook]);
        $outer = Tenants::acme();
        $registry->set($outer);

        try {
            $registry->run(Tenants::globex(), static fn(): string => 'work');
            self::fail('no exception');
        } catch (TenantLifecycleException $error) {
            self::assertSame(TenancyCode::HookActivationFailed, $error->errorCode);
        }

        self::assertSame($outer, $registry->current());
        self::assertSame(['db+Acme', 'db-Acme', 'db+Globex', 'db-Globex', 'db+Acme'], $this->journal->getArrayCopy());
    }

    #[Test]
    #[Group('fail-closed')]
    public function runLeavesTheWorkerUnboundIfTheOuterTenantIsRefusedToo(): void
    {
        $hook = new class implements TenantLifecycleHook {
            private int $activations = 0;

            public function onTenantActivated(TenantContext $context): void
            {
                if (++$this->activations > 1) {
                    throw new RuntimeException("{$context->name} refused");
                }
            }

            public function onTenantDeactivated(TenantContext $previous): void {}
        };
        $registry = new TenantRegistry(hooks: [$hook]);
        $registry->set(Tenants::acme());

        try {
            $registry->run(Tenants::globex(), static fn(): string => 'work');
            self::fail('no exception');
        } catch (TenantLifecycleException $error) {
            self::assertSame(TenancyCode::HookActivationFailed, $error->errorCode);
            self::assertSame('Acme refused', $error->failures[0]->getMessage());
        }

        self::assertNull($registry->currentOrNull());
    }

    #[Test]
    #[Group('fail-closed')]
    public function runLeavesTheWorkerUnboundIfTheOuterReleaseFails(): void
    {
        $registry = $this->registry(new RecordingHook('db', $this->journal, failOnDeactivation: true));
        $registry->set(Tenants::acme());
        try {
            $registry->run(Tenants::globex(), static fn(): string => 'work');
            self::fail('no exception');
        } catch (TenantLifecycleException $error) {
            self::assertSame(TenancyCode::HookDeactivationFailed, $error->errorCode);
        }

        self::assertNull($registry->currentOrNull());
        self::assertSame(['db+Acme', 'db-Acme'], $this->journal->getArrayCopy());
    }

    #[Test]
    public function runBindsTheTenantForTheWorkAndReleasesItAfter(): void
    {
        $registry = $this->registry(new RecordingHook('db', $this->journal));

        $result = $registry->run(Tenants::acme(), static fn(TenantContext $tenant): string => $tenant->name . ' ran as ' . $registry->current()->name);

        self::assertSame('Acme ran as Acme', $result);
        self::assertNull($registry->currentOrNull());
        self::assertSame(['db+Acme', 'db-Acme'], $this->journal->getArrayCopy());
    }

    #[Test]
    public function runRestoresTheTenantThatWasBoundBefore(): void
    {
        $registry = $this->registry(new RecordingHook('db', $this->journal));
        $registry->set(Tenants::acme());

        $registry->run(Tenants::globex(), static fn(TenantContext $tenant): null => null);

        self::assertSame('Acme', $registry->current()->name);
        self::assertSame(['db+Acme', 'db-Acme', 'db+Globex', 'db-Globex', 'db+Acme'], $this->journal->getArrayCopy());
    }

    #[Test]
    #[Group('fail-closed')]
    public function runReleasesTheTenantWhenTheWorkThrows(): void
    {
        $registry = $this->registry(new RecordingHook('db', $this->journal));

        $thrown = null;

        try {
            $registry->run(Tenants::acme(), static fn(TenantContext $tenant): never => throw new LogicException('job failed'));
        } catch (LogicException $error) {
            $thrown = $error;
        }

        self::assertSame('job failed', $thrown->getMessage());

        self::assertNull($registry->currentOrNull());
        self::assertSame(['db+Acme', 'db-Acme'], $this->journal->getArrayCopy());
    }

    #[Test]
    public function aHookFailureWhileRestoringTakesThePlaceOfTheWorksException(): void
    {
        $registry = $this->registry(new RecordingHook('db', $this->journal, failOnDeactivation: true));

        $this->expectException(TenantLifecycleException::class);
        $this->expectExceptionCode(TenancyCode::HookDeactivationFailed->value);

        $registry->run(Tenants::acme(), static fn(TenantContext $tenant): never => throw new RuntimeException('job failed'));
    }

    private function registry(RecordingHook ...$hooks): TenantRegistry
    {
        return new TenantRegistry(new ProcessContextStorage(), array_values($hooks));
    }
}
