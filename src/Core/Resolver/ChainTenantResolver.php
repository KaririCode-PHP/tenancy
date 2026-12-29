<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Core\Resolver;

use KaririCode\Tenancy\Contract\TenantResolver;
use KaririCode\Tenancy\Enum\ResolutionStrategy;
use KaririCode\Tenancy\Exception\ConfigurationException;
use KaririCode\Tenancy\ValueObject\ResolutionResult;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

// ── Resolver: ChainTenantResolver ────────────────────────────────────
// Asks each resolver in order; the first that finds a tenant wins.
// ─────────────────────────────────────────────────────────────────────

/**
 * Tries the resolvers in the order given and answers with the first
 * result that found a raw identifier. When none does, the unresolved
 * result carries every resolver's reason, joined by ` | `, and the
 * strategy of the last one. The order is the security decision: put the
 * strongest source first, the verified token's claim before a header any
 * client can set (ADR-002).
 *
 * Preconditions: at least one resolver, or the constructor throws
 * ConfigurationException (9240).
 *
 * Thread-safety: immutable and shared; the resolvers are stateless.
 *
 * Side effects: debug entries on the PSR-3 logger, with resolver names
 * and reasons, never request values.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Factory\HttpFactory;
 * use KaririCode\Tenancy\Core\Resolver\ChainTenantResolver;
 * use KaririCode\Tenancy\Core\Resolver\HeaderTenantResolver;
 * use KaririCode\Tenancy\Core\Resolver\JwtClaimTenantResolver;
 * use KaririCode\Tenancy\Enum\ResolutionStrategy;
 *
 * $chain = new ChainTenantResolver([new JwtClaimTenantResolver(), new HeaderTenantResolver()]);
 * $request = (new HttpFactory())->createServerRequest('GET', 'https://api.example.com/invoices')
 *     ->withHeader('X-Tenant-ID', '0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e');
 *
 * $result = $chain->resolve($request);
 *
 * assert($result->strategy === ResolutionStrategy::Header);
 * assert($chain->name() === 'chain(jwt(tenant_id), header(X-Tenant-ID))');
 * ```
 *
 * References: ADR-002; Gamma et al. (1994), Chain of Responsibility.
 *
 * @api
 */
final readonly class ChainTenantResolver implements TenantResolver
{
    /** Whether somebody reads the log; the entry of each request is not built for nobody. */
    private bool $isLogged;

    /**
     * @param list<TenantResolver> $resolvers in priority order
     *
     * @throws ConfigurationException 9240 for an empty chain
     */
    public function __construct(
        private array $resolvers,
        private LoggerInterface $logger = new NullLogger(),
    ) {
        if ($resolvers === []) {
            throw ConfigurationException::resolverChainEmpty();
        }

        $this->isLogged = $logger::class !== NullLogger::class;
    }

    #[\Override]
    public function resolve(ServerRequestInterface $request): ResolutionResult
    {
        $reasons = [];
        $strategy = null;

        foreach ($this->resolvers as $resolver) {
            $result = $resolver->resolve($request);

            if ($result->resolved) {
                if ($this->isLogged) {
                    $this->logger->debug('A resolver identified the tenant', ['resolver' => $resolver->name(), 'trace' => $result->trace]);
                }

                return $result;
            }

            $reasons[] = "[{$resolver->name()}] {$result->trace}";
            $strategy = $result->strategy;
        }

        $trace = implode(' | ', $reasons);
        $this->logger->debug('No resolver identified the tenant', ['trace' => $trace]);

        return ResolutionResult::unresolved($strategy ?? ResolutionStrategy::Header, $trace);
    }

    #[\Override]
    public function name(): string
    {
        return 'chain(' . implode(', ', array_map(static fn(TenantResolver $resolver): string => $resolver->name(), $this->resolvers)) . ')';
    }
}
