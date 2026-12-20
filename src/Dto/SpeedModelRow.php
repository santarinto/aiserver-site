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
        public ?BenchmarkTest $benchmark = null,
    ) {
    }

    /**
     * @return array{model: string, periods: array<string, array{decode_tps: ?float, requests: int, tokens: int}>, benchmark: ?array{decode_tps: float, context: string, prompt_tokens: ?int}}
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
            'benchmark' => $this->benchmark?->jsonSerialize(),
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

        $benchmark = null;
        if (isset($data['benchmark']) && is_array($data['benchmark'])) {
            $benchmark = BenchmarkTest::fromArray($data['benchmark']);
        }

        return new self((string) ($data['model'] ?? ''), $periods, $benchmark);
    }
}
