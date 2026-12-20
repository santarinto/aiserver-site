<?php

namespace App\Disk;

final readonly class DiskDirectory
{
    public function __construct(
        public string $name,
        public int $sizeBytes,
        public bool $hasVisionFiles,
    ) {
    }
}
