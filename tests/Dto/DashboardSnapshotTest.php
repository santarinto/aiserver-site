<?php

namespace App\Tests\Dto;

use App\Dto\DashboardSnapshot;
use App\Dto\SnapshotBlock;
use App\Dto\SnapshotStatus;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DashboardSnapshotTest extends TestCase
{
    #[DataProvider('snapshotFixtures')]
    public function testFixtureRoundTrip(string $fixture): void
    {
        $expected = json_decode(
            (string) file_get_contents(__DIR__.'/../Fixtures/snapshot/'.$fixture),
            true,
            512,
            \JSON_THROW_ON_ERROR,
        );

        $snapshot = DashboardSnapshot::fromArray($expected);
        $actual = json_decode(
            json_encode($snapshot, \JSON_THROW_ON_ERROR),
            true,
            512,
            \JSON_THROW_ON_ERROR,
        );

        self::assertSame($expected, $actual);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function snapshotFixtures(): iterable
    {
        yield 'ok' => ['ok.json'];
        yield 'degraded' => ['degraded.json'];
        yield 'unknown' => ['unknown.json'];
    }

    public function testNullValuesArePreservedAsExplicitJsonNulls(): void
    {
        $snapshot = DashboardSnapshot::fromArray($this->loadFixture('degraded.json'));
        $encoded = json_decode(json_encode($snapshot, \JSON_THROW_ON_ERROR), true, 512, \JSON_THROW_ON_ERROR);

        self::assertArrayHasKey('fetched_at', $encoded['blocks']['stats']);
        self::assertNull($encoded['blocks']['stats']['fetched_at']);
        self::assertArrayHasKey('data', $encoded['blocks']['stats']);
        self::assertNull($encoded['blocks']['stats']['data']);
        self::assertSame(
            [['source' => 'clickhouse', 'code' => 'not_configured', 'message' => 'Statistics source is not configured']],
            $encoded['blocks']['stats']['errors'],
        );
        self::assertArrayHasKey('code', $encoded['blocks']['roles']['errors'][0]);
        self::assertNull($encoded['blocks']['roles']['errors'][0]['code']);
    }

    public function testUnknownBlockHasExplicitNullDataAndTimestamp(): void
    {
        self::assertSame(
            [
                'status' => 'unknown',
                'fetched_at' => null,
                'errors' => [],
                'data' => null,
            ],
            SnapshotBlock::unknown()->jsonSerialize(),
        );
    }

    public function testMissingNumericValueStaysNullInsteadOfZero(): void
    {
        $snapshot = DashboardSnapshot::fromArray($this->loadFixture('ok.json'));
        $encoded = json_decode(json_encode($snapshot, \JSON_THROW_ON_ERROR), true, 512, \JSON_THROW_ON_ERROR);

        self::assertArrayHasKey('quant', $encoded['blocks']['engine']['data']);
        self::assertNull($encoded['blocks']['engine']['data']['quant']);
    }

    public function testSnapshotStatusIsDerivedFromBlocks(): void
    {
        $generatedAt = new DateTimeImmutable('2026-12-20T00:00:00Z');

        self::assertSame(
            SnapshotStatus::Unknown,
            (new DashboardSnapshot($generatedAt, []))->status(),
        );
        self::assertSame(
            SnapshotStatus::Ok,
            (new DashboardSnapshot($generatedAt, [
                'a' => new SnapshotBlock(SnapshotStatus::Ok, $generatedAt, ['value' => 1]),
                'b' => new SnapshotBlock(SnapshotStatus::Ok, $generatedAt, ['value' => 2]),
            ]))->status(),
        );
        self::assertSame(
            SnapshotStatus::Degraded,
            (new DashboardSnapshot($generatedAt, [
                'a' => new SnapshotBlock(SnapshotStatus::Ok, $generatedAt, ['value' => 1]),
                'b' => SnapshotBlock::unknown(),
            ]))->status(),
        );
        self::assertSame(
            SnapshotStatus::Degraded,
            (new DashboardSnapshot($generatedAt, [
                'a' => new SnapshotBlock(SnapshotStatus::Stale, $generatedAt, ['value' => 1]),
            ]))->status(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function loadFixture(string $fixture): array
    {
        return json_decode(
            (string) file_get_contents(__DIR__.'/../Fixtures/snapshot/'.$fixture),
            true,
            512,
            \JSON_THROW_ON_ERROR,
        );
    }
}
