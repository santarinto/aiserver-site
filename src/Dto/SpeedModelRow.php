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
        public ?float $parametersB = null,
        public ?string $engine = null,
        public ?string $quant = null,
        public ?string $baseModel = null,
        public ?string $variantLabel = null,
    ) {
    }

    public function quantLabel(): string
    {
        return $this->quant ?? 'Не указан';
    }

    public function baseModelLabel(): string
    {
        return $this->baseModel ?? $this->model;
    }

    public function displayLabel(): string
    {
        if (null !== $this->variantLabel && '' !== trim($this->variantLabel)) {
            return trim($this->variantLabel);
        }

        return $this->baseModelLabel() === $this->model ? '—' : $this->model;
    }

    public function formattedParameters(): string
    {
        if (null === $this->parametersB) {
            return '—';
        }

        $value = $this->parametersB;
        if (abs($value - round($value)) < 0.05) {
            return (string) round($value).'B';
        }

        return rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.').'B';
    }

    /**
     * @return array{model: string, base_model: string, variant_label: ?string, quant: ?string, engine: ?string, parameters_b: ?float, periods: array<string, array{decode_tps: ?float, requests: int, tokens: int}>, benchmark: ?array{decode_tps: float, context: string, prompt_tokens: ?int}}
     */
    public function jsonSerialize(): array
    {
        $periods = [];
        foreach ($this->periods as $period => $stats) {
            $periods[$period] = $stats->jsonSerialize();
        }

        return [
            'model' => $this->model,
            'base_model' => $this->baseModelLabel(),
            'variant_label' => $this->variantLabel,
            'quant' => $this->quant,
            'engine' => $this->engine,
            'parameters_b' => $this->parametersB,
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

        $parametersB = $data['parameters_b'] ?? null;
        $engine = $data['engine'] ?? null;
        $quant = $data['quant'] ?? null;
        $baseModel = $data['base_model'] ?? null;
        $variantLabel = $data['variant_label'] ?? null;

        return new self(
            (string) ($data['model'] ?? ''),
            $periods,
            $benchmark,
            is_numeric($parametersB) ? (float) $parametersB : null,
            is_string($engine) && '' !== trim($engine) ? $engine : null,
            is_string($quant) && '' !== trim($quant) ? $quant : null,
            is_string($baseModel) && '' !== trim($baseModel) ? $baseModel : null,
            is_string($variantLabel) && '' !== trim($variantLabel) ? $variantLabel : null,
        );
    }
}
