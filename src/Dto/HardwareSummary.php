<?php

namespace App\Dto;

final readonly class HardwareSummary
{
    public function __construct(
        public ?string $gpusLabel = null,
        public ?float $usedMiB = null,
        public ?float $totalMiB = null,
        public ?float $freeMiB = null,
        public ?string $largestName = null,
        public ?float $largestUsedMiB = null,
    ) {
    }

    public function hasVram(): bool
    {
        return null !== $this->usedMiB && null !== $this->totalMiB && null !== $this->freeMiB;
    }

    public function formattedUsed(): string
    {
        return $this->formatGiB($this->usedMiB);
    }

    public function formattedTotal(): string
    {
        return $this->formatGiB($this->totalMiB);
    }

    public function formattedFree(): string
    {
        return $this->formatGiB($this->freeMiB);
    }

    public function formattedLargestUsed(): string
    {
        return $this->formatGiB($this->largestUsedMiB);
    }

    private function formatGiB(?float $mib): string
    {
        if (null === $mib) {
            return '—';
        }

        return number_format($mib / 1024, 1, '.', ' ').' ГиБ';
    }
}
