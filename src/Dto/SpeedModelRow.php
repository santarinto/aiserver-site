<?php

namespace App\Dto;

use JsonSerializable;

final readonly class SpeedModelRow implements JsonSerializable
{
    /**
     * @param array<string, PeriodStats> $periods
     */
    public function __construct(
        public string $model,
        public array $periods,
    ) {
    }

    /**
     * @return array{model: string, periods: array<string, array{decode_tps: ?float, requests: int, tokens: int}>}
     */
    public function jsonSerialize(): array
    {
        $periods = [];
        foreach ($this->periods as $period => $stats) {
            $periods[$period] = $stats->jsonSerialize();
        }

        return [
            'model' => $this->model,
            'periods' => $periods,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $periods = [];
        foreach (SpeedReport::PERIODS as $period) {
            $raw = $data['periods'][$period] ?? [];
            $periods[$period] = PeriodStats::fromArray(is_array($raw) ? $raw : []);
        }

        return new self((string) ($data['model'] ?? ''), $periods);
    }
}
