<?php

namespace App\Dto;

use DateTimeImmutable;
use DateTimeZone;
use JsonSerializable;

final readonly class SpeedReport implements JsonSerializable
{
    public const array PERIODS = ['1h', '24h', '30d', 'all'];

    /**
     * @param list<SpeedModelRow> $models
     * @param list<SnapshotError> $errors
     */
    public function __construct(
        public DateTimeImmutable $generatedAt,
        public SpeedFilter $filter,
        public array $models,
        public array $errors = [],
        public bool $ok = true,
    ) {
    }

    public function generatedAtMoscow(): string
    {
        return $this->generatedAt
            ->setTimezone(new DateTimeZone('Europe/Moscow'))
            ->format('d.m.Y H:i:s');
    }

    /**
     * @return list<array{baseModel: string, models: list<SpeedModelRow>}>
     */
    public function modelGroups(): array
    {
        $groups = [];
        foreach ($this->models as $row) {
            $baseModel = $row->baseModelLabel();
            $groups[$baseModel] ??= ['baseModel' => $baseModel, 'models' => []];
            $groups[$baseModel]['models'][] = $row;
        }

        return array_values($groups);
    }

    public function fastestModel(string $period): ?SpeedModelRow
    {
        if (!in_array($period, self::PERIODS, true)) {
            return null;
        }

        $leader = null;
        $fastest = null;
        foreach ($this->models as $row) {
            $speed = ($row->periods[$period] ?? null)?->decodeTps;
            if (null === $speed) {
                continue;
            }
            if (null === $fastest || $speed > $fastest) {
                $fastest = $speed;
                $leader = $row;
            }
        }

        return $leader;
    }

    public function mostRequestedModel(): ?SpeedModelRow
    {
        $leader = null;
        $most = null;
        foreach ($this->models as $row) {
            $requests = $row->periods['all']->requests ?? 0;
            if (null === $most || $requests > $most) {
                $most = $requests;
                $leader = $row;
            }
        }

        return $leader;
    }

    /**
     * @return array{status: string, generated_at: string, filter: string, periods: list<string>, models: list<array{model: string, periods: array<string, array{decode_tps: ?float, requests: int, tokens: int}>}>, errors: list<array{source: string, code: ?string, message: string}>}
     */
    public function jsonSerialize(): array
    {
        return [
            'status' => $this->ok ? 'ok' : 'error',
            'generated_at' => $this->generatedAt
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d\TH:i:s\Z'),
            'filter' => $this->filter->value,
            'periods' => self::PERIODS,
            'models' => array_map(
                static fn (SpeedModelRow $row): array => $row->jsonSerialize(),
                array_values($this->models),
            ),
            'errors' => array_map(
                static fn (SnapshotError $error): array => $error->jsonSerialize(),
                array_values($this->errors),
            ),
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $models = [];
        foreach ($data['models'] ?? [] as $rawModel) {
            if (is_array($rawModel)) {
                $models[] = SpeedModelRow::fromArray($rawModel);
            }
        }

        $errors = [];
        foreach ($data['errors'] ?? [] as $rawError) {
            if (is_array($rawError)) {
                $errors[] = SnapshotError::fromArray($rawError);
            }
        }

        return new self(
            generatedAt: new DateTimeImmutable((string) ($data['generated_at'] ?? 'now'), new DateTimeZone('UTC')),
            filter: SpeedFilter::from((string) ($data['filter'] ?? SpeedFilter::All->value)),
            models: $models,
            errors: $errors,
            ok: 'ok' === ($data['status'] ?? 'ok'),
        );
    }
}
