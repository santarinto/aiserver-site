<?php

namespace App\Tests\Dto;

use App\Dto\PeriodStats;
use PHPUnit\Framework\TestCase;

final class PeriodStatsTest extends TestCase
{
    public function testFormatsTokensInReadableForm(): void
    {
        self::assertSame('0', (new PeriodStats(null, 0, 0))->formattedTokens());
        self::assertSame('999', (new PeriodStats(null, 1, 999))->formattedTokens());
        self::assertSame('1k', (new PeriodStats(null, 1, 1_000))->formattedTokens());
        self::assertSame('110k', (new PeriodStats(null, 1, 110_000))->formattedTokens());
        self::assertSame('123.5k', (new PeriodStats(null, 1, 123_456))->formattedTokens());
        self::assertSame('1M', (new PeriodStats(null, 1, 1_000_000))->formattedTokens());
        self::assertSame('1.6M', (new PeriodStats(null, 1, 1_600_000))->formattedTokens());
        self::assertSame('1.64M', (new PeriodStats(null, 1, 1_640_000))->formattedTokens());
    }
}
