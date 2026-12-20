<?php

namespace App\Service;

use App\Adapter\BenchApiAdapter;
use App\Adapter\StatusApiAdapter;
use App\Adapter\V1HealthAdapter;
use App\Adapter\V1StatusAdapter;
use App\Dto\DashboardSnapshot;
use App\Dto\SnapshotBlock;
use DateTimeImmutable;
use DateTimeZone;

final class SnapshotProvider
{
    public function __construct(
        private readonly StatusApiAdapter $statusApiAdapter,
        private readonly BenchApiAdapter $benchApiAdapter,
        private readonly V1HealthAdapter $healthAdapter,
        private readonly V1StatusAdapter $statusAdapter,
    ) {
    }

    public function current(): DashboardSnapshot
    {
        return new DashboardSnapshot(
            generatedAt: new DateTimeImmutable('now', new DateTimeZone('UTC')),
            blocks: [
                'engine' => $this->statusApiAdapter->fetch(),
                'benchmarks' => $this->benchApiAdapter->fetch(),
                'health' => $this->healthAdapter->fetch(),
                'status' => $this->statusAdapter->fetch(),
                'stats' => SnapshotBlock::unknown(),
                'hardware' => SnapshotBlock::unknown(),
            ],
        );
    }
}
