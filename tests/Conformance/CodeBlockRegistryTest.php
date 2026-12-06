<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Tests\Conformance;

use KaririCode\Exception\ErrorCodeTable;
use KaririCode\Tenancy\Exception\TenancyCode;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * TenancyCode against the ecosystem registry of record, CODE-BLOCKS.md of
 * kariricode/exception, read from the installed package (ADR-008).
 */
#[CoversNothing]
final class CodeBlockRegistryTest extends TestCase
{
    private const string REGISTRY = __DIR__ . '/../../vendor/kariricode/exception/CODE-BLOCKS.md';

    private const int FIRST = 9200;

    private const int LAST = 9299;

    #[Test]
    public function tenancyCodeIsAValidCodeTable(): void
    {
        $table = new ErrorCodeTable(TenancyCode::class);

        self::assertSame('TN', $table->prefix);
        self::assertSame([self::FIRST, self::LAST], [$table->block->first, $table->block->last]);
    }

    /**
     * The registry lists the block and the prefix as this package's claim,
     * from kariricode/exception 2.0.3 on, and no other row overlaps them.
     */
    #[Test]
    public function theRegistryLeavesTheBlockToThisPackage(): void
    {
        $registry = file(self::REGISTRY, FILE_IGNORE_NEW_LINES);
        self::assertIsArray($registry);
        $rows = 0;
        $claims = 0;

        foreach ($registry as $line) {
            if (preg_match('/\A\| (\d{4})–(\d{4}) \| ([A-Z0-9—]+) \| ([^|]+?) \| (released|claimed|proposed|reserved) \|/u', $line, $row) !== 1) {
                continue;
            }

            ++$rows;
            $overlaps = (int) $row[1] <= self::LAST && (int) $row[2] >= self::FIRST;
            $ours = $row[4] === 'kariricode/tenancy';

            if ($ours) {
                self::assertSame([(string) self::FIRST, (string) self::LAST, 'TN'], [$row[1], $row[2], $row[3]], $line);
                self::assertContains($row[5], ['claimed', 'released'], $line);
                ++$claims;
            }

            self::assertFalse($overlaps && !$ours, 'block taken by ' . $row[4]);
            self::assertFalse(!$ours && $row[3] === 'TN', 'prefix TN taken by ' . $row[4]);
        }

        self::assertGreaterThan(30, $rows, 'the registry table was read');
        self::assertSame(1, $claims, 'the registry lists the block for kariricode/tenancy');
    }

    #[Test]
    public function codesFollowTheDocumentedLayout(): void
    {
        $ranges = [
            'identifying the tenant' => [9200, 9209],
            'the registry and its hooks' => [9210, 9219],
            'scopes and isolation data' => [9220, 9229],
            'the loader' => [9230, 9239],
            'configuration' => [9240, 9249],
        ];

        foreach (TenancyCode::cases() as $case) {
            $inRange = array_filter($ranges, static fn(array $range): bool => $case->value >= $range[0] && $case->value <= $range[1]);
            self::assertCount(1, $inRange, $case->name . ' sits in a documented range');
        }
    }
}
