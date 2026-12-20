<?php

namespace App\Dto;

final readonly class ServerStatus
{
    public const string AVAILABLE = 'available';
    public const string BUSY = 'busy';
    public const string UNAVAILABLE = 'unavailable';
    public const string UNKNOWN = 'unknown';

    public function __construct(
        public string $state,
        public string $label,
        public string $detail = '',
    ) {
    }

    public function isAvailable(): bool
    {
        return self::AVAILABLE === $this->state;
    }
}
