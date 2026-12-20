<?php

namespace App\Dto;

use JsonSerializable;

final readonly class BenchmarkTest implements JsonSerializable
{
    public function __construct(
        public float $decodeTps,
        public string $context,
        public ?int $promptTokens = null,
    ) {
    }

    /**
     * @return array{decode_tps: float, context: string, prompt_tokens: ?int}
     */
    public function jsonSerialize(): array
    {
        return [
            'decode_tps' => $this->decodeTps,
            'context' => $this->context,
            'prompt_tokens' => $this->promptTokens,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): ?self
    {
        $decodeTps = $data['decode_tps'] ?? null;
        $context = $data['context'] ?? null;
        if (!is_numeric($decodeTps) || !is_string($context) || '' === $context) {
            return null;
        }

        $promptTokens = $data['prompt_tokens'] ?? null;

        return new self(
            decodeTps: (float) $decodeTps,
            context: $context,
            promptTokens: is_numeric($promptTokens) ? (int) $promptTokens : null,
        );
    }
}
