<?php

namespace App\Dto;

use JsonSerializable;

final readonly class SnapshotError implements JsonSerializable
{
    public function __construct(
        public string $source,
        public string $message,
        public ?string $code = null,
    ) {
    }

    /**
     * @return array{source: string, code: ?string, message: string}
     */
    public function jsonSerialize(): array
    {
        return [
            'source' => $this->source,
            'code' => $this->code,
            'message' => $this->message,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $source = $data['source'] ?? null;
        $message = $data['message'] ?? null;
        $code = $data['code'] ?? null;

        if (!is_string($source) || '' === $source) {
            throw new \InvalidArgumentException('Snapshot error source must be a non-empty string.');
        }

        if (!is_string($message)) {
            throw new \InvalidArgumentException('Snapshot error message must be a string.');
        }

        if (null !== $code && !is_string($code)) {
            throw new \InvalidArgumentException('Snapshot error code must be a string or null.');
        }

        return new self($source, $message, $code);
    }
}
