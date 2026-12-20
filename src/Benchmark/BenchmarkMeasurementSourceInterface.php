<?php

namespace App\Benchmark;

interface BenchmarkMeasurementSourceInterface
{
    /**
     * @return list<BenchmarkMeasurement>
     */
    public function fetchMeasurements(): array;
}
