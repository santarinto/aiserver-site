<?php

namespace App\Dto;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use JsonSerializable;

final readonly class SnapshotBlock implements JsonSerializable
{
    /**
     * @param array<string, mixed>|null $data
     * @param list<SnapshotError>       $errors
     */
    public function __construct(
        public SnapshotStatus $status,
        public ?DateTimeImmutable $fetchedAt,
        public ?array $data = null,
        public array $errors = [],
    ) {
    }

    public static function unknown(): self
    {
        return new self(SnapshotStatus::Unknown, null);
    }

    /**
     * @return array{status: string, fetched_at: ?string, errors: list<array{source: string, code: ?string, message: string}>, data: object|null}
     */
    public function jsonSerialize(): array
    {
        return [
            'status' => $this->status->value,
            'fetched_at' => self::formatTimestamp($this->fetchedAt),
            'errors' => array_map(
                static fn (SnapshotError $error): array => $error->jsonSerialize(),
                array_values($this->errors),
            ),
            'data' => null === $this->data ? null : (object) $this->data,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $status = $data['status'] ?? null;
        if (!is_string($status)) {
            throw new InvalidArgumentException('Snapshot block status must be a string.');
        }

        $fetchedAt = $data['fetched_at'] ?? null;
        if (null !== $fetchedAt && !is_string($fetchedAt)) {
            throw new InvalidArgumentException('Snapshot block fetched_at must be an ISO-8601 string or null.');
        }

        $rawErrors = $data['errors'] ?? [];
        if (!is_array($rawErrors)) {
            throw new InvalidArgumentException('Snapshot block errors must be a list.');
        }

        $errors = [];
        foreach ($rawErrors as $rawError) {
            if (!is_array($rawError)) {
                throw new InvalidArgumentException('Each snapshot block error must be an object.');
            }
            $errors[] = SnapshotError::fromArray($rawError);
        }

        $blockData = $data['data'] ?? null;
        if (null !== $blockData && !is_array($blockData)) {
            throw new InvalidArgumentException('Snapshot block data must be an object or null.');
        }

        return new self(
            status: SnapshotStatus::from($status),
            fetchedAt: null === $fetchedAt ? null : new DateTimeImmutable($fetchedAt),
            data: $blockData,
            errors: $errors,
        );
    }

    private static function formatTimestamp(?DateTimeImmutable $timestamp): ?string
    {
        return $timestamp?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
