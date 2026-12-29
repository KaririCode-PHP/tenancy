<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Unit\Core\Registry;

use ArrayObject;
use Countable;
use KaririCode\Tenancy\Core\Registry\ProcessContextStorage;
use KaririCode\Tenancy\Tests\Support\Tenants;
use KaririCode\Tenancy\ValueObject\CurrentTenant;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ProcessContextStorageTest extends TestCase
{
    #[Test]
    public function aSlotHoldsTheLastValueStoredUnderItsType(): void
    {
        $storage = new ProcessContextStorage();
        $first = new CurrentTenant(Tenants::acme());
        $second = new CurrentTenant(Tenants::globex());

        $storage->store(CurrentTenant::class, $first);
        $storage->store(CurrentTenant::class, $second);

        self::assertSame($second, $storage->find(CurrentTenant::class));
    }

    #[Test]
    public function anEmptySlotIsNull(): void
    {
        self::assertNull((new ProcessContextStorage())->find(CurrentTenant::class));
    }

    #[Test]
    public function aValueOfAnotherTypeIsNotReturned(): void
    {
        $storage = new ProcessContextStorage();

        // The contract forbids it; the storage still never returns it.
        $storage->store(CurrentTenant::class, new stdClass());

        self::assertNull($storage->find(CurrentTenant::class));
    }

    #[Test]
    public function aSlotUnderAnInterfaceReturnsTheObjectThatImplementsIt(): void
    {
        $storage = new ProcessContextStorage();
        $values = new ArrayObject(['trace']);

        $storage->store(Countable::class, $values);

        self::assertSame($values, $storage->find(Countable::class));
    }

    #[Test]
    public function clearEmptiesEverySlot(): void
    {
        $storage = new ProcessContextStorage();
        $storage->store(CurrentTenant::class, new CurrentTenant(Tenants::acme()));
        $storage->store(ArrayObject::class, new ArrayObject());

        $storage->clear();

        self::assertNull($storage->find(CurrentTenant::class));
        self::assertNull($storage->find(ArrayObject::class));
    }
}
