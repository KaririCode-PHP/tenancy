<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Support;

use KaririCode\Http\Core\Message\Response;
use KaririCode\Tenancy\Core\Registry\TenantRegistry;
use KaririCode\Tenancy\ValueObject\TenantContext;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

// ── Support: RecordingHandler ────────────────────────────────────────
// A PSR-15 handler that answers 204 and notes the tenant it ran with.
// ─────────────────────────────────────────────────────────────────────

final class RecordingHandler implements RequestHandlerInterface
{
    public int $calls = 0;

    public ?TenantContext $tenant = null;

    public function __construct(private readonly ?TenantRegistry $registry = null) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        ++$this->calls;
        $this->tenant = $this->registry?->currentOrNull();

        return new Response(204);
    }
}
