<?php

namespace App\Hardware;

interface GpuProcessSourceInterface
{
    /**
     * @return list<GpuProcess>
     */
    public function fetchProcesses(): array;
}
