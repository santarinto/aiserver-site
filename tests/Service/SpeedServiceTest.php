<?php

namespace App\Tests\Service;

use App\Benchmark\BenchmarkProviderInterface;
use App\Classification\ClientClassifier;
use App\Classification\EngineLabelResolver;
use App\Dto\BenchmarkTest;
use App\Dto\InferenceSample;
use App\Dto\SpeedFilter;
use App\Dto\SpeedSamplesResult;
use App\Parameters\ModelMetadata;
use App\Parameters\ModelMetadataProviderInterface;
use App\Parameters\ModelParametersProviderInterface;
use App\Service\SpeedRepositoryInterface;
use App\Service\SpeedService;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class SpeedServiceTest extends TestCase
{
    private const array RULES = [
        'ignore' => ['bench', '*-bench', '*probe*', '*smoke*', '*check*'],
        'chat' => ['web-chat'],
        'chat_sources' => ['chat_history'],
    ];

    public function testAggregatesWeightedSpeedByModelPeriodAndFilter(): void
    {
        $now = new DateTimeImmutable('2026-12-20 12:00:00', new DateTimeZone('UTC'));
        $repository = new FakeSpeedRepository(SpeedSamplesResult::ok([
            $this->sample('chat_history', 'model-alpha', 'web-chat', $now, 1800, 900, 3.0),
            $this->sample('chat_history', 'model-alpha', 'web-chat', $now, 7200, 100, 2.0),
            $this->sample('stats_requests', 'model-beta', 'agent-cli', $now, 2 * 86400, 600, 4.0),
            $this->sample('stats_requests', 'model-gamma', 'smoke-probe', $now, 600, 1000, 1.0),
            $this->sample('chat_history', 'model-delta', 'web-chat', $now, 31 * 86400, 50, 5.0),
        ]));
        $service = new SpeedService($repository, new ClientClassifier(self::RULES), new ArrayAdapter(), new FakeBenchmarkProvider(), new FakeModelParametersProvider(), new EngineLabelResolver(), new FakeModelMetadataProvider());

        $report = $service->report(SpeedFilter::All, $now);
        $encoded = $report->jsonSerialize();

        self::assertSame('ok', $encoded['status']);
        self::assertSame('2026-12-20T12:00:00Z', $encoded['generated_at']);
        self::assertSame('20.12.2026 15:00:00', $report->generatedAtMoscow());
        self::assertSame('all', $encoded['filter']);
        self::assertSame(['1h', '24h', '30d', 'all'], $encoded['periods']);
        self::assertSame(['model-alpha', 'model-beta', 'model-delta'], array_column($encoded['models'], 'model'));

        $alpha = $encoded['models'][0]['periods'];
        self::assertSame(300.0, $alpha['1h']['decode_tps']);
        self::assertSame(1, $alpha['1h']['requests']);
        self::assertSame(900, $alpha['1h']['tokens']);
        self::assertSame(200.0, $alpha['24h']['decode_tps']);
        self::assertSame(2, $alpha['24h']['requests']);
        self::assertSame(1000, $alpha['24h']['tokens']);
        self::assertSame(200.0, $alpha['30d']['decode_tps']);
        self::assertSame(200.0, $alpha['all']['decode_tps']);

        $beta = $encoded['models'][1]['periods'];
        self::assertNull($beta['1h']['decode_tps']);
        self::assertSame(0, $beta['1h']['requests']);
        self::assertNull($beta['24h']['decode_tps']);
        self::assertSame(150.0, $beta['30d']['decode_tps']);
        self::assertSame(1, $beta['30d']['requests']);
        self::assertSame(150.0, $beta['all']['decode_tps']);

        $delta = $encoded['models'][2]['periods'];
        self::assertNull($delta['30d']['decode_tps']);
        self::assertSame(10.0, $delta['all']['decode_tps']);

        $chat = $service->report(SpeedFilter::Chat, $now)->jsonSerialize();
        self::assertSame(['model-alpha', 'model-delta'], array_column($chat['models'], 'model'));

        $agent = $service->report(SpeedFilter::Agent, $now)->jsonSerialize();
        self::assertSame(['model-beta'], array_column($agent['models'], 'model'));

        self::assertSame(3, $repository->calls);
    }

    public function testChoosesDominantEngineAndMapsItsLabel(): void
    {
        $now = new DateTimeImmutable('2026-12-20 12:00:00', new DateTimeZone('UTC'));
        $repository = new FakeSpeedRepository(SpeedSamplesResult::ok([
            $this->sample('stats_requests', 'model-alpha', 'agent-cli', $now, 600, 100, 2.0, 'maya'),
            $this->sample('stats_requests', 'model-alpha', 'agent-cli', $now, 500, 100, 2.0, 'maya'),
            $this->sample('stats_requests', 'model-alpha', 'agent-cli', $now, 400, 100, 2.0, 'llama-server'),
            $this->sample('stats_requests', 'model-beta', 'agent-cli', $now, 300, 100, 2.0, 'llama-server'),
        ]));
        $service = new SpeedService(
            $repository,
            new ClientClassifier(self::RULES),
            new ArrayAdapter(),
            new FakeBenchmarkProvider(),
            new FakeModelParametersProvider(),
            new EngineLabelResolver(),
            new FakeModelMetadataProvider(),
        );

        $encoded = $service->report(SpeedFilter::Agent, $now)->jsonSerialize();

        self::assertSame('project-maya', $encoded['models'][0]['engine']);
        self::assertSame('llama.cpp', $encoded['models'][1]['engine']);
    }

    public function testSortsModelsByAllTimeTokensDescending(): void
    {
        $now = new DateTimeImmutable('2026-12-20 12:00:00', new DateTimeZone('UTC'));
        $repository = new FakeSpeedRepository(SpeedSamplesResult::ok([
            $this->sample('stats_requests', 'many-requests-small-tokens', 'agent-cli', $now, 600, 10, 1.0),
            $this->sample('stats_requests', 'many-requests-small-tokens', 'agent-cli', $now, 500, 10, 1.0),
            $this->sample('stats_requests', 'many-requests-small-tokens', 'agent-cli', $now, 400, 10, 1.0),
            $this->sample('stats_requests', 'one-request-large-tokens', 'agent-cli', $now, 300, 5000, 10.0),
        ]));
        $service = new SpeedService($repository, new ClientClassifier(self::RULES), new ArrayAdapter(), new FakeBenchmarkProvider(), new FakeModelParametersProvider(), new EngineLabelResolver(), new FakeModelMetadataProvider());

        $encoded = $service->report(SpeedFilter::All, $now)->jsonSerialize();

        self::assertSame(
            ['one-request-large-tokens', 'many-requests-small-tokens'],
            array_column($encoded['models'], 'model'),
        );
        self::assertSame(5000, $encoded['models'][0]['periods']['all']['tokens']);
        self::assertSame(30, $encoded['models'][1]['periods']['all']['tokens']);
    }

    public function testCachesSuccessfulReportPerFilter(): void
    {
        $now = new DateTimeImmutable('2026-12-20 12:00:00', new DateTimeZone('UTC'));
        $repository = new FakeSpeedRepository(SpeedSamplesResult::ok([
            $this->sample('stats_requests', 'model-alpha', 'agent-cli', $now, 600, 100, 2.0),
        ]));
        $service = new SpeedService($repository, new ClientClassifier(self::RULES), new ArrayAdapter(), new FakeBenchmarkProvider(), new FakeModelParametersProvider(), new EngineLabelResolver(), new FakeModelMetadataProvider());

        $first = $service->report(SpeedFilter::Agent, $now);
        $second = $service->report(SpeedFilter::Agent, $now);

        self::assertSame(1, $repository->calls);
        self::assertSame($first->jsonSerialize(), $second->jsonSerialize());
        self::assertSame(50.0, $second->jsonSerialize()['models'][0]['periods']['1h']['decode_tps']);
    }

    public function testRepositoryFailureReturnsErrorReportAndIsNotCached(): void
    {
        $now = new DateTimeImmutable('2026-12-20 12:00:00', new DateTimeZone('UTC'));
        $repository = new FakeSpeedRepository(SpeedSamplesResult::failure('unavailable', 'ClickHouse is unavailable'));
        $service = new SpeedService($repository, new ClientClassifier(self::RULES), new ArrayAdapter(), new FakeBenchmarkProvider(), new FakeModelParametersProvider(), new EngineLabelResolver(), new FakeModelMetadataProvider());

        $report = $service->report(SpeedFilter::All, $now);

        self::assertFalse($report->ok);
        self::assertSame('error', $report->jsonSerialize()['status']);
        self::assertSame([], $report->jsonSerialize()['models']);
        self::assertSame('unavailable', $report->errors[0]->code);
        self::assertSame('ClickHouse is unavailable', $report->errors[0]->message);

        $service->report(SpeedFilter::All, $now);
        self::assertSame(2, $repository->calls);
    }

    public function testAttachesBenchmarkAndSurvivesProviderFailure(): void
    {
        $now = new DateTimeImmutable('2026-12-20 12:00:00', new DateTimeZone('UTC'));
        $repository = new FakeSpeedRepository(SpeedSamplesResult::ok([
            $this->sample('stats_requests', 'model-alpha', 'agent-cli', $now, 600, 100, 2.0),
        ]));
        $benchmarkProvider = new FakeBenchmarkProvider([
            'model-alpha' => new BenchmarkTest(42.5, '32k', 33000),
        ]);
        $service = new SpeedService(
            $repository,
            new ClientClassifier(self::RULES),
            new ArrayAdapter(),
            $benchmarkProvider,
            new FakeModelParametersProvider(),
            new EngineLabelResolver(),
            new FakeModelMetadataProvider(),
        );

        $first = $service->report(SpeedFilter::All, $now)->jsonSerialize();
        $second = $service->report(SpeedFilter::All, $now)->jsonSerialize();

        self::assertSame(
            ['decode_tps' => 42.5, 'context' => '32k', 'prompt_tokens' => 33000],
            $first['models'][0]['benchmark'],
        );
        self::assertSame($first['models'][0]['benchmark'], $second['models'][0]['benchmark']);
        self::assertSame(1, $benchmarkProvider->calls);

        $failing = new SpeedService(
            $repository,
            new ClientClassifier(self::RULES),
            new ArrayAdapter(),
            new FakeBenchmarkProvider([], true),
            new FakeModelParametersProvider(),
            new EngineLabelResolver(),
            new FakeModelMetadataProvider(),
        )->report(SpeedFilter::All, $now);

        self::assertTrue($failing->ok);
        self::assertCount(1, $failing->models);
        self::assertNull($failing->jsonSerialize()['models'][0]['benchmark']);
    }

    public function testAttachesParametersAndSurvivesProviderFailure(): void
    {
        $now = new DateTimeImmutable('2026-12-20 12:00:00', new DateTimeZone('UTC'));
        $repository = new FakeSpeedRepository(SpeedSamplesResult::ok([
            $this->sample('stats_requests', 'model-alpha', 'agent-cli', $now, 600, 100, 2.0),
        ]));
        $service = new SpeedService(
            $repository,
            new ClientClassifier(self::RULES),
            new ArrayAdapter(),
            new FakeBenchmarkProvider(),
            new FakeModelParametersProvider(['model-alpha' => 35.0]),
            new EngineLabelResolver(),
            new FakeModelMetadataProvider(),
        );

        $encoded = $service->report(SpeedFilter::All, $now)->jsonSerialize();
        self::assertSame(35.0, $encoded['models'][0]['parameters_b']);

        $failing = new SpeedService(
            $repository,
            new ClientClassifier(self::RULES),
            new ArrayAdapter(),
            new FakeBenchmarkProvider(),
            new FakeModelParametersProvider([], true),
            new EngineLabelResolver(),
            new FakeModelMetadataProvider(),
        )->report(SpeedFilter::All, $now);

        self::assertTrue($failing->ok);
        self::assertNull($failing->jsonSerialize()['models'][0]['parameters_b']);
        self::assertSame('—', $failing->models[0]->formattedParameters());
    }

    public function testShowsQuantFromMetadataOrSamplesAndMarksUnknownAndOriginal(): void
    {
        $now = new DateTimeImmutable('2026-12-20 12:00:00', new DateTimeZone('UTC'));
        $repository = new FakeSpeedRepository(SpeedSamplesResult::ok([
            $this->sample('stats_requests', 'runtime-aliased', 'agent-cli', $now, 600, 100, 2.0, 'llama-server', 'UD-Q5_K_XL'),
            $this->sample('stats_requests', 'runtime-quantized', 'agent-cli', $now, 600, 100, 2.0, 'llama-server', 'q4_k_m'),
            $this->sample('stats_requests', 'runtime-quantized', 'agent-cli', $now, 500, 100, 2.0, 'llama-server', 'q4_k_m'),
            $this->sample('stats_requests', 'runtime-original', 'agent-cli', $now, 600, 100, 2.0, 'llama-server', 'BF16'),
            $this->sample('stats_requests', 'runtime-unknown', 'agent-cli', $now, 600, 100, 2.0, 'maya'),
        ]));
        $metadata = new FakeModelMetadataProvider([
            'runtime-aliased' => new ModelMetadata('Example Model', 'Example', 'UD-Q4_K_M', 'llama-server', 35.0),
        ]);
        $service = new SpeedService(
            $repository,
            new ClientClassifier(self::RULES),
            new ArrayAdapter(),
            new FakeBenchmarkProvider(),
            new FakeModelParametersProvider(),
            new EngineLabelResolver(),
            $metadata,
        );

        $rows = [];
        foreach ($service->report(SpeedFilter::Agent, $now)->models as $row) {
            $rows[$row->model] = $row;
        }

        self::assertSame('UD-Q4_K_M', $rows['runtime-aliased']->quant);
        self::assertSame('Q4_K_M', $rows['runtime-quantized']->quant);
        self::assertSame('Оригинал', $rows['runtime-original']->quant);
        self::assertNull($rows['runtime-unknown']->quant);
        self::assertSame('Не указан', $rows['runtime-unknown']->quantLabel());
        self::assertSame('Q4_K_M', $rows['runtime-quantized']->jsonSerialize()['quant']);
    }

    public function testQuantMetadataFailureFallsBackToSamples(): void
    {
        $now = new DateTimeImmutable('2026-12-20 12:00:00', new DateTimeZone('UTC'));
        $repository = new FakeSpeedRepository(SpeedSamplesResult::ok([
            $this->sample('stats_requests', 'model-alpha', 'agent-cli', $now, 600, 100, 2.0, 'llama-server', 'Q8_0'),
        ]));
        $service = new SpeedService(
            $repository,
            new ClientClassifier(self::RULES),
            new ArrayAdapter(),
            new FakeBenchmarkProvider(),
            new FakeModelParametersProvider(),
            new EngineLabelResolver(),
            new FakeModelMetadataProvider([], true),
        );

        $row = $service->report(SpeedFilter::Agent, $now)->models[0];

        self::assertSame('Q8_0', $row->quant);
    }

    public function testGroupsRowsByBaseModelWithoutMergingVersionsAndKeepsAllVariants(): void
    {
        $now = new DateTimeImmutable('2026-12-20 12:00:00', new DateTimeZone('UTC'));
        $repository = new FakeSpeedRepository(SpeedSamplesResult::ok([
            $this->sample('chat_history', 'qwen4-chat-q4', 'web-chat', $now, 600, 400, 2.0, null, 'Q4_K_M'),
            $this->sample('chat_history', 'qwen4-chat-original', 'web-chat', $now, 600, 300, 2.0, null, 'F16'),
            $this->sample('chat_history', 'other-base', 'web-chat', $now, 600, 200, 2.0, null, 'Q8_0'),
            $this->sample('chat_history', 'qwen4-chat-q8', 'web-chat', $now, 600, 100, 2.0, null, 'Q8_0'),
        ]));
        $metadata = new FakeModelMetadataProvider([
            'qwen4-chat-q4' => new ModelMetadata('Qwen4-35B-A3B', 'Qwen4', 'Q4_K_M', 'llama-server', 35.0),
            'qwen4-chat-original' => new ModelMetadata('Qwen4-35B-A3B', 'Qwen4', 'F16', 'llama-server', 35.0),
            'qwen4-chat-q8' => new ModelMetadata('Qwen4-35B-A3B', 'Qwen4', 'Q8_0', 'llama-server', 35.0),
            'other-base' => new ModelMetadata('Qwen3-Coder-Next', 'Qwen3', 'Q8_0', 'llama-server', 80.0),
        ]);
        $service = new SpeedService(
            $repository,
            new ClientClassifier(self::RULES),
            new ArrayAdapter(),
            new FakeBenchmarkProvider(),
            new FakeModelParametersProvider(),
            new EngineLabelResolver(),
            $metadata,
        );

        $report = $service->report(SpeedFilter::Chat, $now);
        $encoded = $report->jsonSerialize();
        $groups = $report->modelGroups();

        self::assertCount(2, $groups);
        self::assertSame('Qwen4', $groups[0]['baseModel']);
        self::assertSame(['qwen4-chat-q4', 'qwen4-chat-original', 'qwen4-chat-q8'], array_map(
            static fn ($row): string => $row->model,
            $groups[0]['models'],
        ));
        self::assertSame(['Q4_K_M', 'Оригинал', 'Q8_0'], array_map(
            static fn ($row): string => $row->quantLabel(),
            $groups[0]['models'],
        ));
        self::assertSame(['35B-A3B', '35B-A3B', '35B-A3B'], array_map(
            static fn ($row): string => $row->modificationLabel(),
            $groups[0]['models'],
        ));
        self::assertSame('Qwen3', $groups[1]['baseModel']);
        self::assertSame('Coder-Next', $groups[1]['models'][0]->modificationLabel());
        self::assertCount(1, $groups[1]['models']);
        self::assertCount(4, $encoded['models']);
        self::assertSame('Qwen4', $encoded['models'][0]['base_model']);
        self::assertSame('35B-A3B', $encoded['models'][0]['modification']);
        self::assertSame('Q4_K_M', $encoded['models'][0]['quant']);
    }

    public function testSeparatesDifferentVersionsSharingMetadataFamily(): void
    {
        $now = new DateTimeImmutable('2026-12-20 12:00:00', new DateTimeZone('UTC'));
        $repository = new FakeSpeedRepository(SpeedSamplesResult::ok([
            $this->sample('chat_history', 'giga-4', 'web-chat', $now, 600, 200, 2.0, null, 'Q8_0'),
            $this->sample('chat_history', 'giga-35', 'web-chat', $now, 600, 100, 2.0, null, 'Q4_K_M'),
        ]));
        $metadata = new FakeModelMetadataProvider([
            'giga-4' => new ModelMetadata('GigaChat4-37B-A4B', 'GigaChat', 'Q8_0', 'llama-server', 37.0, 4.0),
            'giga-35' => new ModelMetadata('GigaChat3.5-432B-A28B', 'GigaChat', 'Q4_K_M', 'llama-server', 432.0, 28.0),
        ]);
        $service = new SpeedService(
            $repository,
            new ClientClassifier(self::RULES),
            new ArrayAdapter(),
            new FakeBenchmarkProvider(),
            new FakeModelParametersProvider(),
            new EngineLabelResolver(),
            $metadata,
        );

        $groups = $service->report(SpeedFilter::Chat, $now)->modelGroups();

        self::assertCount(2, $groups);
        self::assertSame('GigaChat4', $groups[0]['baseModel']);
        self::assertSame('37B-A4B', $groups[0]['models'][0]->modificationLabel());
        self::assertSame('GigaChat3.5', $groups[1]['baseModel']);
        self::assertSame('432B-A28B', $groups[1]['models'][0]->modificationLabel());
    }

    private function sample(
        string $source,
        string $model,
        ?string $client,
        DateTimeImmutable $now,
        int $secondsAgo,
        float $tokens,
        float $decodeSeconds,
        ?string $engine = null,
        ?string $modelQuant = null,
    ): InferenceSample {
        return new InferenceSample(
            source: $source,
            timestamp: $now->modify(sprintf('-%d seconds', $secondsAgo)),
            model: $model,
            client: $client,
            tokens: $tokens,
            decodeSeconds: $decodeSeconds,
            engine: $engine,
            modelQuant: $modelQuant,
        );
    }
}

final class FakeSpeedRepository implements SpeedRepositoryInterface
{
    public int $calls = 0;

    public function __construct(
        private readonly SpeedSamplesResult $result,
    ) {
    }

    public function fetchSamples(): SpeedSamplesResult
    {
        ++$this->calls;

        return $this->result;
    }
}

final class FakeBenchmarkProvider implements BenchmarkProviderInterface
{
    public int $calls = 0;

    /**
     * @param array<string, BenchmarkTest> $benchmarks
     */
    public function __construct(
        private readonly array $benchmarks = [],
        private readonly bool $fail = false,
    ) {
    }

    public function findForModels(array $models): array
    {
        ++$this->calls;
        if ($this->fail) {
            throw new \RuntimeException('benchmark source is unavailable');
        }

        $result = [];
        foreach ($models as $model) {
            $result[$model] = $this->benchmarks[$model] ?? null;
        }

        return $result;
    }
}

final class FakeModelMetadataProvider implements ModelMetadataProviderInterface
{
    /**
     * @param array<string, ModelMetadata> $metadata
     */
    public function __construct(
        private readonly array $metadata = [],
        private readonly bool $fail = false,
    ) {
    }

    public function findMetadataForModels(array $models): array
    {
        if ($this->fail) {
            throw new \RuntimeException('metadata source is unavailable');
        }

        $result = [];
        foreach ($models as $model) {
            $result[$model] = $this->metadata[$model] ?? null;
        }

        return $result;
    }

    public function findBaseModelsForModels(array $models): array
    {
        if ($this->fail) {
            throw new \RuntimeException('metadata source is unavailable');
        }

        $result = [];
        foreach ($models as $model) {
            $result[$model] = $this->metadata[$model]?->name ?? $model;
        }

        return $result;
    }
}

final class FakeModelParametersProvider implements ModelParametersProviderInterface
{
    /**
     * @param array<string, float> $parameters
     */
    public function __construct(
        private readonly array $parameters = [],
        private readonly bool $fail = false,
    ) {
    }

    public function findForModels(array $models): array
    {
        if ($this->fail) {
            throw new \RuntimeException('parameters source is unavailable');
        }

        $result = [];
        foreach ($models as $model) {
            $result[$model] = $this->parameters[$model] ?? null;
        }

        return $result;
    }
}
