<?php

namespace App\Dto;

enum SnapshotStatus: string
{
    case Ok = 'ok';
    case Degraded = 'degraded';
    case Unknown = 'unknown';
    case Stale = 'stale';

    /**
     * @param list<self> $statuses
     */
    public static function aggregate(array $statuses): self
    {
        if ([] === $statuses) {
            return self::Unknown;
        }

        $allOk = true;
        $allUnknown = true;

        foreach ($statuses as $status) {
            $allOk = $allOk && self::Ok === $status;
            $allUnknown = $allUnknown && self::Unknown === $status;
        }

        if ($allOk) {
            return self::Ok;
        }

        if ($allUnknown) {
            return self::Unknown;
        }

        return self::Degraded;
    }
}
