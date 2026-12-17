<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Unit\Enum;

use KaririCode\Tenancy\Enum\ResolutionStrategy;
use KaririCode\Tenancy\Enum\TenantStatus;
use KaririCode\Tenancy\Core\Scope\DatabaseIsolationStrategy;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EnumsTest extends TestCase
{
    #[Test]
    public function onlyAnActiveTenantProcessesRequests(): void
    {
        $allowed = array_filter(TenantStatus::cases(), static fn(TenantStatus $status): bool => $status->allowsRequests());

        self::assertSame([TenantStatus::Active], array_values($allowed));
    }

    #[Test]
    public function onlyATerminatedTenantIsTerminal(): void
    {
        $terminal = array_filter(TenantStatus::cases(), static fn(TenantStatus $status): bool => $status->isTerminal());

        self::assertSame([TenantStatus::Terminated], array_values($terminal));
    }

    #[Test]
    public function storedStatusValuesMapBack(): void
    {
        self::assertSame(
            ['active', 'suspended', 'provisioning', 'terminated'],
            array_column(TenantStatus::cases(), 'value'),
        );
    }

    #[Test]
    public function theDefaultChainPutsTheVerifiedClaimFirst(): void
    {
        self::assertSame(
            [ResolutionStrategy::JwtClaim, ResolutionStrategy::Header, ResolutionStrategy::Subdomain, ResolutionStrategy::PathPrefix],
            ResolutionStrategy::defaultChain(),
        );
    }

    #[Test]
    public function resolverAndStrategyValuesAreTheConfigurationNames(): void
    {
        self::assertSame(['header', 'subdomain', 'jwt_claim', 'path_prefix'], array_column(ResolutionStrategy::cases(), 'value'));
        self::assertSame(['schema_search_path', 'rls_parameter', 'query_condition'], array_column(DatabaseIsolationStrategy::cases(), 'value'));
    }
}
