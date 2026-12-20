<?php

namespace App\Tests\ModelFamilies;

use App\ModelFamilies\DictionaryModelFamilyResolver;
use App\ModelFamilies\ModelFamilyDictionarySourceInterface;
use PHPUnit\Framework\TestCase;

final class DictionaryModelFamilyResolverTest extends TestCase
{
    public function testResolvesExplicitAliasesLabelsAndLeavesUnknownsUnmapped(): void
    {
        $resolver = new DictionaryModelFamilyResolver(new FakeFamilyDictionarySource([
            'stats_requests' => [
                'qwen4-35b-a3b' => ['family' => 'Qwen4', 'label' => '35B-A3B'],
                'qwen4-35b-a3b-vllm' => ['family' => 'Qwen4', 'label' => '35B-A3B · vLLM'],
                'qwen4-fast-sm75' => ['family' => 'Qwen4', 'label' => '35B-A3B · Fast SM75'],
                'conflict-model' => ['family' => 'Qwen4', 'label' => null],
            ],
            'chat_history' => [
                'qwen4-35b-a3b' => ['family' => 'Qwen4', 'label' => '35B-A3B'],
                'qwen4-fast-sm75' => ['family' => 'Qwen4', 'label' => '35B-A3B · Fast SM75'],
                'conflict-model' => ['family' => 'Qwen3', 'label' => null],
            ],
        ]));

        $result = $resolver->resolveModelFamilies([
            'qwen4-35b-a3b' => ['stats_requests', 'chat_history'],
            'qwen4-35b-a3b-vllm' => ['stats_requests'],
            'qwen4-fast-sm75' => ['stats_requests'],
            'Qwen3.5-9B' => ['chat_history'],
            'conflict-model' => ['stats_requests', 'chat_history'],
        ]);

        self::assertSame('Qwen4', $result['qwen4-35b-a3b']?->family);
        self::assertSame('35B-A3B', $result['qwen4-35b-a3b']?->label);
        self::assertSame('35B-A3B · vLLM', $result['qwen4-35b-a3b-vllm']?->label);
        self::assertSame('35B-A3B · Fast SM75', $result['qwen4-fast-sm75']?->label);
        self::assertNull($result['Qwen3.5-9B']);
        self::assertNull($result['conflict-model']);
    }

    public function testSourceFailureLeavesAllUnknown(): void
    {
        $resolver = new DictionaryModelFamilyResolver(new ThrowingFamilyDictionarySource());

        $result = $resolver->resolveModelFamilies(['qwen4-35b-a3b' => ['stats_requests']]);

        self::assertNull($result['qwen4-35b-a3b']);
    }
}

final class FakeFamilyDictionarySource implements ModelFamilyDictionarySourceInterface
{
    /**
     * @param array<string, array<string, array{family: string, label: ?string}>> $aliases
     */
    public function __construct(private readonly array $aliases)
    {
    }

    public function fetchAliases(): array
    {
        return $this->aliases;
    }
}

final class ThrowingFamilyDictionarySource implements ModelFamilyDictionarySourceInterface
{
    public function fetchAliases(): array
    {
        throw new \RuntimeException('dictionary unavailable');
    }
}
