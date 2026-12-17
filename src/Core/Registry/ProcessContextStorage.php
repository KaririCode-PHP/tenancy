<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Core\Registry;

use KaririCode\Contract\Context\ContextStorage;

// ── Registry: ProcessContextStorage ──────────────────────────────────
// One context for the whole process: the fallback ContextStorage.
// ─────────────────────────────────────────────────────────────────────

/**
 * Keeps the slots of the kariricode/contract ContextStorage in plain
 * memory, one set for the process. That is right under PHP-FPM, where the
 * process serves one request, and in a persistent worker that serves one
 * request at a time and releases the tenant after each one (kariricode/
 * runtime with RuntimeSandboxAdapter). TenantRegistry uses it when the
 * application has no ContextStorage; under a runtime that interleaves
 * requests in one process (coroutines, fibers), pass the runtime's
 * storage instead, which keeps one context per coroutine or fiber.
 *
 * Preconditions: store() receives an instance of the type it names, as
 * the contract requires; find() returns null for an empty slot.
 *
 * Thread-safety: one context for every request of the process; not for
 * interleaved requests.
 *
 * Side effects: store() and clear() change the slots.
 *
 * Example:
 *
 *     $registry = new TenantRegistry(new ProcessContextStorage()); // what new TenantRegistry() does
 *
 * References: ADR-009; kariricode/contract ADR-005 (ContextStorage);
 * Spec V4.3.3 §12.
 *
 * @api
 */
final class ProcessContextStorage implements ContextStorage
{
    /** @var array<class-string, object> */
    private array $slots = [];

    /**
     * @template T of object
     *
     * @param class-string<T> $type
     * @param T               $value
     */
    #[\Override]
    public function store(string $type, object $value): void
    {
        $this->slots[$type] = $value;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $type
     *
     * @return T|null
     */
    #[\Override]
    public function find(string $type): ?object
    {
        $value = $this->slots[$type] ?? null;

        return $value instanceof $type ? $value : null;
    }

    #[\Override]
    public function clear(): void
    {
        $this->slots = [];
    }
}
