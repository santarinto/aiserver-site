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
        public ?string $modification = null,
    ) {
    }

    public function quantLabel(): string
    {
        return $this->quant ?? 'Не указан';
    }

    public function quantGlossaryKey(): ?string
    {
        if (null === $this->quant || '' === trim($this->quant)) {
            return null;
        }

        $value = trim($this->quant);

        return 'Оригинал' === $value
            ? 'ОРИГИНАЛ'
            : (function_exists('mb_strtoupper') ? mb_strtoupper($value) : strtoupper($value));
    }

    public function baseModelLabel(): string
    {
        return $this->baseModel ?? $this->model;
    }

    public function modificationLabel(): string
    {
        if (null !== $this->modification && '' !== trim($this->modification)) {
            return trim($this->modification);
        }

        return $this->model;
    }

    /**
     * @return list<array{text: string, term: ?string}>
     */
    public function modificationLabelParts(): array
    {
        $pattern = '/(?<![A-Za-z0-9])((?:A)?\d+(?:\.\d+)?B|VLM|VL)(?![A-Za-z0-9])/i';
        $pieces = preg_split($pattern, $this->modificationLabel(), -1, PREG_SPLIT_DELIM_CAPTURE);
        if (false === $pieces) {
            return [['text' => $this->modificationLabel(), 'term' => null]];
        }

        $parts = [];
        foreach ($pieces as $piece) {
            if ('' === $piece) {
                continue;
            }
            $term = null;
            if (1 === preg_match('/^(?:(?:A)?\d+(?:\.\d+)?B|VLM|VL)$/i', $piece)) {
                $upper = strtoupper($piece);
                $term = in_array($upper, ['VL', 'VLM'], true) ? 'VLM' : $upper;
            }
            $parts[] = ['text' => $piece, 'term' => $term];
        }

        return $parts;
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
     * @return array{model: string, base_model: string, modification: string, quant: ?string, engine: ?string, parameters_b: ?float, periods: array<string, array{decode_tps: ?float, requests: int, tokens: int}>, benchmark: ?array{decode_tps: float, context: string, prompt_tokens: ?int}}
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
            'modification' => $this->modificationLabel(),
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
        $modification = $data['modification'] ?? null;

        return new self(
            (string) ($data['model'] ?? ''),
            $periods,
            $benchmark,
            is_numeric($parametersB) ? (float) $parametersB : null,
            is_string($engine) && '' !== trim($engine) ? $engine : null,
            is_string($quant) && '' !== trim($quant) ? $quant : null,
            is_string($baseModel) && '' !== trim($baseModel) ? $baseModel : null,
            is_string($modification) && '' !== trim($modification) ? $modification : null,
        );
    }
}
