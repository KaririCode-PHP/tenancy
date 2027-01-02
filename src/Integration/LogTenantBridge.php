<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Integration;

use KaririCode\Tenancy\Core\Registry\TenantRegistry;
use KaririCode\Tenancy\Core\Scope\LogScope;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Stringable;

// ── Bridge: LogTenantBridge ──────────────────────────────────────────
// A PSR-3 logger that tags every entry with the tenant.
// ─────────────────────────────────────────────────────────────────────

/**
 * Decorates a PSR-3 logger so every entry written while a tenant is
 * bound carries `tenant_id` and `tenant_name`, keys the application set
 * winning (LogScope). It reads the registry on every call, so entries
 * after the tenant is released are not tagged. AbstractLogger routes the
 * level methods to log().
 *
 * Preconditions: inject the bridge by its class; binding PSR-3's
 * LoggerInterface to it would make the provider wrap it in itself.
 *
 * Thread-safety: no state of its own; the tenant comes from the
 * registry's ContextStorage on every call.
 *
 * Side effects: those of the inner logger.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Tenancy\Core\Registry\TenantRegistry;
 * use KaririCode\Tenancy\Core\Scope\LogScope;
 * use KaririCode\Tenancy\Integration\LogTenantBridge;
 * use KaririCode\Tenancy\ValueObject\TenantContext;
 * use KaririCode\Tenancy\ValueObject\TenantId;
 * use Psr\Log\AbstractLogger;
 *
 * $sink = new class extends AbstractLogger {
 *     public array $context = [];
 *     public function log($level, string|Stringable $message, array $context = []): void
 *     {
 *         $this->context = $context;
 *     }
 * };
 * $id = TenantId::fromString('0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e');
 * $acme = TenantContext::forTenant($id, 'Acme Corp', schemaName: 'tenant_acme');
 * $registry = new TenantRegistry();
 * $logger = new LogTenantBridge($sink, new LogScope(), $registry);
 *
 * $registry->run($acme, static fn () => $logger->info('Invoice issued', ['invoice' => 42]));
 *
 * assert($sink->context['tenant_name'] === 'Acme Corp' && $sink->context['invoice'] === 42);
 * ```
 *
 * References: ADR-003; PSR-3.
 *
 * @see https://www.php-fig.org/psr/psr-3/
 *
 * @api
 */
final class LogTenantBridge extends AbstractLogger
{
    public function __construct(
        private readonly LoggerInterface $inner,
        private readonly LogScope $scope,
        private readonly TenantRegistry $registry,
    ) {}

    /** @param array<mixed> $context */
    #[\Override]
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $tenant = $this->registry->currentOrNull();

        // By position: PSR-3 fixes the order of the parameters, and a logger may name them in its own way
        $this->inner->log(...[$level, $message, $tenant === null ? $context : $this->scope->enrich($context, $tenant)]);
    }
}
