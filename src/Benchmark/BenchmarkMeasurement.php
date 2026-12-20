<?php

namespace App\Benchmark;

final readonly class BenchmarkMeasurement
{
    public function __construct(
        public int $modelId,
        public string $modelName,
        public string $family,
        public string $quant,
        public int $runId,
        public string $engine,
        public string $startedAt,
        public string $bucket,
        public float $decodeTps,
        public ?int $promptTokens,
    ) {
    }
}
