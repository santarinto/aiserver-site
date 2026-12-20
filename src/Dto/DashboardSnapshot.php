<?php

namespace App\Dto;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use JsonSerializable;

final readonly class DashboardSnapshot implements JsonSerializable
{
    public const int SCHEMA_VERSION = 1;

    /**
     * @param array<string, SnapshotBlock> $blocks
     */
    public function __construct(
        public DateTimeImmutable $generatedAt,
        public array $blocks,
    ) {
    }

    public function status(): SnapshotStatus
    {
        $statuses = [];
        foreach ($this->blocks as $block) {
            $statuses[] = $block->status;
        }

        return SnapshotStatus::aggregate($statuses);
    }

    /**
     * @return array{schema_version: int, generated_at: string, status: string, blocks: object}
     */
    public function jsonSerialize(): array
    {
        $blocks = [];
        foreach ($this->blocks as $name => $block) {
            $blocks[$name] = $block->jsonSerialize();
        }

        return [
            'schema_version' => self::SCHEMA_VERSION,
            'generated_at' => $this->generatedAt
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d\TH:i:s\Z'),
            'status' => $this->status()->value,
            'blocks' => (object) $blocks,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        if (self::SCHEMA_VERSION !== ($data['schema_version'] ?? null)) {
            throw new InvalidArgumentException('Unsupported snapshot schema version.');
        }

        $generatedAt = $data['generated_at'] ?? null;
        if (!is_string($generatedAt)) {
            throw new InvalidArgumentException('Snapshot generated_at must be an ISO-8601 string.');
        }

        $rawBlocks = $data['blocks'] ?? null;
        if (!is_array($rawBlocks)) {
            throw new InvalidArgumentException('Snapshot blocks must be an object.');
        }

        $blocks = [];
        foreach ($rawBlocks as $name => $rawBlock) {
            if (!is_string($name) || '' === $name) {
                throw new InvalidArgumentException('Snapshot block name must be a non-empty string.');
            }
            if (!is_array($rawBlock)) {
                throw new InvalidArgumentException('Each snapshot block must be an object.');
            }

            $blocks[$name] = SnapshotBlock::fromArray($rawBlock);
        }

        return new self(new DateTimeImmutable($generatedAt), $blocks);
    }
}
