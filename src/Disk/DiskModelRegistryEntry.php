<?php

namespace App\Disk;

final readonly class DiskModelRegistryEntry
{
    /**
     * @param list<string> $keys
     */
    public function __construct(
        public string $name,
        public ?float $paramsB,
        public ?string $engine,
        public array $keys,
    ) {
    }
}
