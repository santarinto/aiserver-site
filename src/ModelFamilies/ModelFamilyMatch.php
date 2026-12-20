<?php

namespace App\ModelFamilies;

final readonly class ModelFamilyMatch
{
    public function __construct(
        public string $family,
        public ?string $label = null,
    ) {
    }
}
