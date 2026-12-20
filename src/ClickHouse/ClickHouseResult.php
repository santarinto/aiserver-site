<?php

namespace App\ClickHouse;

final readonly class ClickHouseResult
{
    /**
     * @param list<array<string, mixed>> $rows
     */
    private function __construct(
        public bool $ok,
        public array $rows,
        public ?string $errorCode = null,
        public ?string $errorMessage = null,
    ) {
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    public static function ok(array $rows): self
    {
        return new self(true, $rows);
    }

    public static function failure(string $code, string $message): self
    {
        return new self(false, [], $code, $message);
    }
}
