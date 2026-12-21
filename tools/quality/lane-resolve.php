<?php

declare(strict_types=1);

/*
 * The workload of the lane tenancy-resolve, for kcode perf:cachegrind
 * (Specification 4.8.1 §13.4, E-078): every request of a multi-tenant
 * application passes TenantMiddleware. Devkit passes the number of passes
 * in $argv[1] and counts the instructions of one steady pass. A pass sends
 * 1,000 requests, alternating two tenants, through the middleware: the
 * header resolver, the UUID check, a loader in memory, the status check,
 * the binding in the registry and the release of the previous tenant; the
 * handler reads the bound tenant. It reads every answer (E-094), and a run
 * whose count of answers for the right tenant differs from the expected
 * one fails (ADR-013).
 */

use KaririCode\Http\Core\Factory\HttpFactory;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Tenancy\Contract\TenantLoader;
use KaririCode\Tenancy\Core\Bootstrap\ResolveTenant;
use KaririCode\Tenancy\Core\Middleware\TenantMiddleware;
use KaririCode\Tenancy\Core\Registry\TenantRegistry;
use KaririCode\Tenancy\Core\Resolver\ChainTenantResolver;
use KaririCode\Tenancy\Core\Resolver\HeaderTenantResolver;
use KaririCode\Tenancy\Enum\TenantStatus;
use KaririCode\Tenancy\ValueObject\TenantContext;
use KaririCode\Tenancy\ValueObject\TenantId;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// The cycle collector runs when its root buffer fills, at sizes unrelated to the
// middleware, and would move a count from one run to the next (§13.4).
gc_disable();

const LANE_REQUESTS = 1_000;

$tenants = [];
foreach (['0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9e' => ['Acme Corp', 'tenant_acme'], '0190a5c1-7a4e-7b2c-9d3e-4f5a6b7c8d9f' => ['Globex', 'tenant_globex']] as $uuid => [$name, $schema]) {
    $tenants[$uuid] = TenantContext::forTenant(TenantId::fromString($uuid), $name, TenantStatus::Active, $schema);
}

$loader = new readonly class ($tenants) implements TenantLoader {
    /** @param array<string, TenantContext> $tenants */
    public function __construct(private array $tenants) {}

    #[\Override]
    public function find(TenantId $id): ?TenantContext
    {
        return $this->tenants[$id->value] ?? null;
    }
};

$registry = new TenantRegistry();
$factory = new HttpFactory();
$middleware = new TenantMiddleware(new ResolveTenant(new ChainTenantResolver([new HeaderTenantResolver()]), $registry, $loader), $factory);
$handler = new readonly class ($registry, $factory) implements RequestHandlerInterface {
    public function __construct(private TenantRegistry $registry, private HttpFactory $factory) {}

    #[\Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->factory->createResponse(200, $this->registry->current()->schemaName);
    }
};

$requests = [];
foreach (array_keys($tenants) as $uuid) {
    $requests[] = [new ServerRequest('GET', '/orders', ['X-Tenant-ID' => $uuid]), $tenants[$uuid]->schemaName];
}

$passes = (int) ($argv[1] ?? 1);
$served = 0;
for ($pass = 0; $pass < $passes; ++$pass) {
    for ($i = 0; $i < LANE_REQUESTS; ++$i) {
        [$request, $schema] = $requests[$i % 2];
        $response = $middleware->process($request, $handler);
        $served += $response->getStatusCode() === 200 && $response->getReasonPhrase() === $schema ? 1 : 0;
    }
}

$registry->clear();

if ($served !== $passes * LANE_REQUESTS) {
    fwrite(STDERR, sprintf("The lane read %d of %d answers.\n", $served, $passes * LANE_REQUESTS));
    exit(1);
}
