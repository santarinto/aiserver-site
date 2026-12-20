<?php

namespace App\Disk;

interface DiskDirectorySourceInterface
{
    /**
     * @return array<string, DiskDirectory> keyed by directory name
     */
    public function fetchDirectories(): array;
}
