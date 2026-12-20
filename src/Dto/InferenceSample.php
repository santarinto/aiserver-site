<?php

namespace App\Dto;

use DateTimeImmutable;

final readonly class InferenceSample
{
    public function __construct(
        public string $source,
        public DateTimeImmutable $timestamp,
        public string $model,
        public ?string $client,
        public float $tokens,
        public float $decodeSeconds,
        public ?string $engine = null,
        public ?string $modelQuant = null,
    ) {
    }
}
