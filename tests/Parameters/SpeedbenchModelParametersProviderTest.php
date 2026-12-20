<?php

namespace App\Tests\Parameters;

use App\Parameters\ModelMetadata;
use App\Parameters\ModelMetadataSourceInterface;
use App\Parameters\SpeedbenchModelParametersProvider;
use PHPUnit\Framework\TestCase;

final class SpeedbenchModelParametersProviderTest extends TestCase
{
    public function testUsesLocalMappingBeforeMetadataAndNameParsing(): void
    {
        $provider = $this->provider(
            [new ModelMetadata('Example Model', 'Example', 'Q4_K_M', 'llama-server', 35.0)],
            [],
            ['runtime-mapped' => 7],
        );

        $result = $provider->findForModels(['runtime-mapped', 'Example-Model-35B']);

        self::assertSame(7.0, $result['runtime-mapped']);
        self::assertSame(35.0, $result['Example-Model-35B']);
    }

    public function testUsesAliasAndPostgresMetadataForRuntimeNameWithoutParameters(): void
    {
        $provider = $this->provider(
            [
                new ModelMetadata('Example Model', 'Example', 'Q4_K_M', 'llama-server', 321.0),
                new ModelMetadata('Example Model', 'Example', 'Q8_0', 'llama-server', 321.0),
            ],
            ['runtime-alias' => ['name' => 'Example Model', 'quant' => 'Q4_K_M', 'engine' => 'llama-server']],
        );

        $result = $provider->findForModels(['runtime-alias', 'runtime-alias']);

        self::assertSame(321.0, $result['runtime-alias']);
    }

    public function testParsesModelNamesAndLeavesUnknownAsNull(): void
    {
        $provider = $this->provider([], []);

        $result = $provider->findForModels([
            'NVIDIA-Nemotron-3.5-Bolt-74B-A9B-UD',
            'gpt-oss-20b',
            'Ornith-1.5-9B',
            'Qwen3-Coder-30B-A3B-Instruct',
            'Qwen3-Coder-Next',
            'qwen4-heretic-v2-ud-q5-k-xl-mtp',
        ]);

        self::assertSame(74.0, $result['NVIDIA-Nemotron-3.5-Bolt-74B-A9B-UD']);
        self::assertSame(20.0, $result['gpt-oss-20b']);
        self::assertSame(9.0, $result['Ornith-1.5-9B']);
        self::assertSame(30.0, $result['Qwen3-Coder-30B-A3B-Instruct']);
        self::assertNull($result['Qwen3-Coder-Next']);
        self::assertNull($result['qwen4-heretic-v2-ud-q5-k-xl-mtp']);
    }

    public function testSourceFailureFallsBackToMappingAndNameParsing(): void
    {
        $provider = new SpeedbenchModelParametersProvider(
            new ThrowingModelMetadataSource(),
            $this->writeFile('bench_aliases_', []),
            $this->writeFile('model_params_', ['runtime-mapped' => 20]),
        );

        $result = $provider->findForModels(['runtime-mapped', 'Model-9B', 'unknown']);

        self::assertSame(20.0, $result['runtime-mapped']);
        self::assertSame(9.0, $result['Model-9B']);
        self::assertNull($result['unknown']);
    }

    public function testResolvesMetadataAndQuantFromAliasOrExactName(): void
    {
        $provider = $this->provider(
            [
                new ModelMetadata('Example Model', 'Example Family', 'Q4_K_M', 'llama-server', 321.0),
                new ModelMetadata('Example Model', 'Example Family', 'Q8_0', 'llama-server', 321.0),
            ],
            ['runtime-alias' => ['name' => 'Example Model', 'quant' => 'Q4_K_M', 'engine' => 'llama-server']],
        );

        $result = $provider->findMetadataForModels(['runtime-alias', 'unknown-model']);

        self::assertSame('Q4_K_M', $result['runtime-alias']?->quant);
        self::assertSame('Example Family', $result['runtime-alias']?->family);
        self::assertSame(321.0, $result['runtime-alias']?->paramsB);
        self::assertNull($result['unknown-model']);
    }

    public function testResolvesBaseModelsFromMetadataAliasesAndKnownVariantSuffixes(): void
    {
        $provider = $this->provider(
            [
                new ModelMetadata('GLM-5.3-Flash Maya-M', 'GLM-5.3-Flash', 'IQ2_S', 'maya', 321.0),
                new ModelMetadata('GLM-5.3-Flash Maya-M', 'GLM-5.3-Flash', 'Q2_K_S', 'llama-server', 321.0),
                new ModelMetadata('Qwen4-35B-A3B', 'Qwen4', 'UD-Q4_K_M', 'llama-server', 35.0),
                new ModelMetadata('Qwen4-35B-A3B', 'Qwen4', 'UD-Q6_K', 'llama-server', 35.0),
                new ModelMetadata('Qwen4-35B-A3B-Uncensored', 'Qwen4', 'Q8_0', 'llama-server', 35.0),
                new ModelMetadata('Qwen4', 'Qwen4', 'UD-IQ1_S', 'maya', 35.0),
            ],
            [
                'qwen4-35b-a3b' => ['name' => 'Qwen4-35B-A3B', 'quant' => 'UD-Q4_K_M', 'engine' => 'llama-server'],
                'glm-5.3-flash' => ['name' => 'GLM-5.3-Flash Maya-M', 'quant' => 'IQ2_S', 'engine' => 'maya'],
            ],
        );

        $bases = $provider->findBaseModelsForModels([
            'qwen4-35b-a3b',
            'qwen4-35b-a3b-vllm',
            'qwen4-fast-sm75',
            'glm-5.3-flash',
            'NVIDIA-Nemotron-3.5-Bolt-74B-A9B-UD',
            'NVIDIA-Nemotron-3.5-Bolt-74B-A9B-24GB',
            'Qwen3-Coder-Next',
            'qwen3.8-flash-next-unsloth-ud',
        ]);

        self::assertSame('Qwen4-35B-A3B', $bases['qwen4-35b-a3b']);
        self::assertSame('Qwen4-35B-A3B', $bases['qwen4-35b-a3b-vllm']);
        self::assertSame('Qwen4-35B-A3B', $bases['qwen4-fast-sm75']);
        self::assertSame('GLM-5.3-Flash', $bases['glm-5.3-flash']);
        self::assertSame('NVIDIA-Nemotron-3.5-Bolt-74B-A9B', $bases['NVIDIA-Nemotron-3.5-Bolt-74B-A9B-UD']);
        self::assertSame('NVIDIA-Nemotron-3.5-Bolt-74B-A9B', $bases['NVIDIA-Nemotron-3.5-Bolt-74B-A9B-24GB']);
        self::assertSame('Qwen3-Coder-Next', $bases['Qwen3-Coder-Next']);
        self::assertSame('qwen3.8-flash-next', $bases['qwen3.8-flash-next-unsloth-ud']);
    }

    public function testMissingFilesDoNotThrow(): void
    {
        $provider = new SpeedbenchModelParametersProvider(
            new FakeModelMetadataSource([]),
            '/nonexistent/bench_aliases.local.php',
            '/nonexistent/model_params.local.php',
        );

        self::assertSame(['Model-35B' => 35.0, 'unknown' => null], $provider->findForModels(['Model-35B', 'unknown']));
    }

    /**
     * @param list<ModelMetadata> $metadata
     * @param array<string, mixed> $aliases
     * @param array<string, mixed> $mapping
     */
    private function provider(array $metadata, array $aliases, array $mapping = []): SpeedbenchModelParametersProvider
    {
        return new SpeedbenchModelParametersProvider(
            new FakeModelMetadataSource($metadata),
            $this->writeFile('bench_aliases_', $aliases),
            $this->writeFile('model_params_', $mapping),
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    private function writeFile(string $prefix, array $data): string
    {
        $path = tempnam(sys_get_temp_dir(), $prefix);
        if (false === $path) {
            throw new \RuntimeException('Cannot create temporary file.');
        }
        file_put_contents($path, '<?php return '.var_export($data, true).';');

        return $path;
    }
}

final class FakeModelMetadataSource implements ModelMetadataSourceInterface
{
    /**
     * @param list<ModelMetadata> $models
     */
    public function __construct(
        private readonly array $models,
    ) {
    }

    public function fetchModels(): array
    {
        return $this->models;
    }
}

final class ThrowingModelMetadataSource implements ModelMetadataSourceInterface
{
    public function fetchModels(): array
    {
        throw new \RuntimeException('Postgres is unavailable');
    }
}
