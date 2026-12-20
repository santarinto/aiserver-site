<?php

namespace App\Tests\Dto;

use App\Dto\PeriodStats;
use App\Dto\SpeedFilter;
use App\Dto\SpeedModelRow;
use App\Dto\SpeedReport;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class SpeedReportTest extends TestCase
{
    public function testFindsFastestModelsPerPeriodAndMostRequestedModel(): void
    {
        $report = new SpeedReport(
            new DateTimeImmutable('2026-12-20 12:00:00', new DateTimeZone('UTC')),
            SpeedFilter::Agent,
            [
                $this->row('fast-24h', 400.0, 300.0, 5),
                $this->row('fast-all', 200.0, 500.0, 10),
                $this->row('many-requests', 100.0, 150.0, 50),
                $this->row('without-24h', null, 600.0, 1),
            ],
        );

        self::assertSame('fast-24h', $report->fastestModel('24h')?->model);
        self::assertSame('without-24h', $report->fastestModel('all')?->model);
        self::assertSame('many-requests', $report->mostRequestedModel()?->model);
        self::assertNull($report->fastestModel('unknown'));
    }

    public function testReturnsNullLeadersForEmptyReport(): void
    {
        $report = new SpeedReport(
            new DateTimeImmutable('2026-12-20 12:00:00', new DateTimeZone('UTC')),
            SpeedFilter::Agent,
            [],
        );

        self::assertNull($report->fastestModel('24h'));
        self::assertNull($report->mostRequestedModel());
    }

    private function row(string $model, ?float $decode24h, ?float $decodeAll, int $requests): SpeedModelRow
    {
        $periods = [];
        foreach (SpeedReport::PERIODS as $period) {
            $periods[$period] = match ($period) {
                '24h' => new PeriodStats($decode24h, $decode24h === null ? 0 : 1, $decode24h === null ? 0 : (int) $decode24h),
                'all' => new PeriodStats($decodeAll, $requests, $decodeAll === null ? 0 : (int) $decodeAll * $requests),
                default => new PeriodStats(null, 0, 0),
            };
        }

        return new SpeedModelRow($model, $periods);
    }
}
