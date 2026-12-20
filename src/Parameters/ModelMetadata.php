<?php

namespace App\Parameters;

final readonly class ModelMetadata
{
    public function __construct(
        public string $name,
        public string $family,
        public string $quant,
        public string $engine,
        public float $paramsB,
        public ?float $activeParamsB = null,
    ) {
    }
}
