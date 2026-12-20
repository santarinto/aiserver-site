<?php

namespace App\Dto;

use JsonSerializable;

final readonly class PeriodStats implements JsonSerializable
{
    public function __construct(
        public ?float $decodeTps,
        public int $requests,
        public int $tokens,
    ) {
    }

    public function formattedTokens(): string
    {
        if ($this->tokens >= 1_000_000) {
            return rtrim(rtrim(number_format($this->tokens / 1_000_000, 2, '.', ''), '0'), '.').'M';
        }

        if ($this->tokens >= 1_000) {
            return rtrim(rtrim(number_format($this->tokens / 1_000, 1, '.', ''), '0'), '.').'k';
        }

        return (string) $this->tokens;
    }

    /**
     * @return array{decode_tps: ?float, requests: int, tokens: int}
     */
    public function jsonSerialize(): array
    {
        return [
            'decode_tps' => $this->decodeTps,
            'requests' => $this->requests,
            'tokens' => $this->tokens,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $decodeTps = $data['decode_tps'] ?? null;

        return new self(
            decodeTps: is_numeric($decodeTps) ? (float) $decodeTps : null,
            requests: (int) ($data['requests'] ?? 0),
            tokens: (int) ($data['tokens'] ?? 0),
        );
    }
}
