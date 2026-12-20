<?php

namespace App\Benchmark;

use App\Dto\BenchmarkTest;

interface BenchmarkProviderInterface
{
    /**
     * @param list<string> $models
     *
     * @return array<string, ?BenchmarkTest>
     */
    public function findForModels(array $models): array;
}
