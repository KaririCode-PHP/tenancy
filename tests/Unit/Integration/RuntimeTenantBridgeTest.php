<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Unit\Integration;

use ArrayObject;
use KaririCode\Tenancy\Integration\RuntimeSandboxAdapter;
use KaririCode\Tenancy\Integration\RuntimeTenantBridge;
use KaririCode\Tenancy\Integration\TenantSnapshot;
use KaririCode\Tenancy\Core\Registry\TenantRegistry;
use KaririCode\Tenancy\Tests\Support\RecordingHook;
use KaririCode\Tenancy\Tests\Support\Tenants;
use KaririCode\Runtime\Core\Sandbox\RequestSandbox;
use KaririCode\Runtime\Core\Sandbox\SandboxSnapshot;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RuntimeTenantBridgeTest extends TestCase
{
    /** @var ArrayObject<int, string> */
    private ArrayObject $journal;

    private TenantRegistry $registry;

    protected function setUp(): void
    {
        $this->journal = new ArrayObject();
        $this->registry = new TenantRegistry(hooks: [new RecordingHook('db', $this->journal)]);
    }

    #[Test]
    public function theSnapshotHoldsTheTenantBoundBeforeTheRequest(): void
    {
        $bridge = new RuntimeTenantBridge($this->registry);
        $empty = $bridge->snapshot();
        $this->registry->set(Tenants::acme());
        $bound = $bridge->snapshot();

        self::assertNull($empty->context);
        self::assertSame('Acme', $bound->context?->name);
    }

    #[Test]
    #[Group('fail-closed')]
    public function restoringAnEmptySnapshotReleasesTheTenantAndItsHooks(): void
    {
        $bridge = new RuntimeTenantBridge($this->registry);
        $before = $bridge->snapshot();
        $this->registry->set(Tenants::acme());

        $bridge->restore($before);
        $bridge->restore($before);

        self::assertNull($this->registry->currentOrNull());
        self::assertSame(['db+Acme', 'db-Acme'], $this->journal->getArrayCopy());
    }

    #[Test]
    public function restoringACapturedTenantBindsItAgain(): void
    {
        $bridge = new RuntimeTenantBridge($this->registry);

        $bridge->restore(new TenantSnapshot(Tenants::globex()));

        self::assertSame('Globex', $this->registry->current()->name);
    }

    #[Test]
    public function theAdapterCapturesTheSnapshotUnderItsServiceId(): void
    {
        $this->registry->set(Tenants::acme());

        $snapshot = (new RuntimeSandboxAdapter(new RuntimeTenantBridge($this->registry)))->snapshot();

        self::assertSame('tenancy.tenant', $snapshot->serviceId);
        self::assertSame(RuntimeSandboxAdapter::SERVICE_ID, $snapshot->serviceId);
        self::assertInstanceOf(TenantSnapshot::class, $snapshot->state['tenant']);
        self::assertSame('Acme', $snapshot->state['tenant']->context?->name);
    }

    #[Test]
    public function theAdapterRestoresWhatItCaptured(): void
    {
        $adapter = new RuntimeSandboxAdapter(new RuntimeTenantBridge($this->registry));
        $this->registry->set(Tenants::acme());
        $snapshot = $adapter->snapshot();
        $this->registry->set(Tenants::globex());

        $adapter->restore($snapshot);

        self::assertSame('Acme', $this->registry->current()->name);
    }

    /** A snapshot the adapter did not capture releases the tenant instead of binding unknown data. */
    #[Test]
    #[Group('fail-closed')]
    public function aForeignSnapshotReleasesTheTenant(): void
    {
        $adapter = new RuntimeSandboxAdapter(new RuntimeTenantBridge($this->registry));

        foreach ([[], ['tenant' => 'acme'], ['tenant' => Tenants::acme()]] as $state) {
            $this->registry->set(Tenants::globex());

            $adapter->restore(SandboxSnapshot::capture('other', $state));

            self::assertNull($this->registry->currentOrNull());
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function theRuntimesSandboxReleasesTheTenantAfterEveryRequest(): void
    {
        $sandbox = new RequestSandbox();
        $sandbox->register(RuntimeSandboxAdapter::SERVICE_ID, new RuntimeSandboxAdapter(new RuntimeTenantBridge($this->registry)));

        foreach ([Tenants::acme(), Tenants::globex()] as $tenant) {
            $snapshots = $sandbox->before();
            $this->registry->set($tenant);
            $sandbox->after($snapshots);

            self::assertNull($this->registry->currentOrNull());
        }

        self::assertSame(['db+Acme', 'db-Acme', 'db+Globex', 'db-Globex'], $this->journal->getArrayCopy());
    }
}
