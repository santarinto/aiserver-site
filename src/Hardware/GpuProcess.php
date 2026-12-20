<?php

namespace App\Hardware;

final readonly class GpuProcess
{
    public function __construct(
        public string $processName,
        public float $usedMiB,
    ) {
    }
}
