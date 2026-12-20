<?php

namespace App\Dto;

final readonly class SpeedSamplesResult
{
    /**
     * @param list<InferenceSample> $samples
     */
    private function __construct(
        public bool $ok,
        public array $samples,
        public ?string $errorCode = null,
        public ?string $errorMessage = null,
    ) {
    }

    /**
     * @param list<InferenceSample> $samples
     */
    public static function ok(array $samples): self
    {
        return new self(true, $samples);
    }

    public static function failure(string $code, string $message): self
    {
        return new self(false, [], $code, $message);
    }
}
