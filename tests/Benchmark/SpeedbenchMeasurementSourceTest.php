<?php

namespace App\Tests\Benchmark;

use App\Benchmark\SpeedbenchMeasurementSource;
use PHPUnit\Framework\TestCase;

final class SpeedbenchMeasurementSourceTest extends TestCase
{
    public function testEmptyDsnReturnsNoMeasurements(): void
    {
        $source = new SpeedbenchMeasurementSource('');

        self::assertSame([], $source->fetchMeasurements());
    }

    public function testUnusableDsnReturnsNoMeasurementsWithoutException(): void
    {
        $source = new SpeedbenchMeasurementSource('postgresql://invalid:invalid@localhost:1/missing?connect_timeout=1');

        self::assertSame([], $source->fetchMeasurements());
    }
}
