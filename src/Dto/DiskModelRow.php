<?php

namespace App\Dto;

final readonly class DiskModelRow
{
    public function __construct(
        public string $name,
        public ?float $paramsB,
        public ?string $engine,
        public int $sizeBytes,
        public bool $vision,
    ) {
    }

    public function formattedParameters(): string
    {
        if (null === $this->paramsB) {
            return '—';
        }
        if (abs($this->paramsB - round($this->paramsB)) < 0.05) {
            return (string) round($this->paramsB).'B';
        }

        return rtrim(rtrim(number_format($this->paramsB, 1, '.', ''), '0'), '.').'B';
    }

    public function formattedSizeGb(): string
    {
        return number_format($this->sizeBytes / 1_000_000_000, 1, '.', ' ').' ГБ';
    }

    public function visionLabel(): string
    {
        return $this->vision ? 'да' : 'нет';
    }

    /**
     * @return array{name: string, params_b: ?float, engine: ?string, size_bytes: int, vision: bool}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'params_b' => $this->paramsB,
            'engine' => $this->engine,
            'size_bytes' => $this->sizeBytes,
            'vision' => $this->vision,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $params = $data['params_b'] ?? null;

        return new self(
            (string) ($data['name'] ?? ''),
            is_numeric($params) ? (float) $params : null,
            is_string($data['engine'] ?? null) && '' !== $data['engine'] ? $data['engine'] : null,
            (int) ($data['size_bytes'] ?? 0),
            true === ($data['vision'] ?? false),
        );
    }
}
