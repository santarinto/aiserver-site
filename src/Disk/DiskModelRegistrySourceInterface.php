<?php

namespace App\Disk;

interface DiskModelRegistrySourceInterface
{
    /**
     * @return list<DiskModelRegistryEntry>
     */
    public function fetchEntries(): array;
}
