<?php

namespace App\Service;

use App\Dto\DashboardSnapshot;
use App\Dto\SnapshotBlock;
use DateTimeImmutable;
use DateTimeZone;

final class SnapshotProvider
{
    private const array BLOCK_NAMES = [
        'engine',
        'gpus',
        'roles',
        'queue',
        'benchmarks',
        'stats',
        'hardware',
    ];

    public function current(): DashboardSnapshot
    {
        $blocks = [];
        foreach (self::BLOCK_NAMES as $name) {
            $blocks[$name] = SnapshotBlock::unknown();
        }

        return new DashboardSnapshot(
            generatedAt: new DateTimeImmutable('now', new DateTimeZone('UTC')),
            blocks: $blocks,
        );
    }
}
