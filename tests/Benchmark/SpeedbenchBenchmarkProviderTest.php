<?php

namespace App\Tests\Benchmark;

use App\Benchmark\BenchmarkMeasurement;
use App\Benchmark\BenchmarkMeasurementSourceInterface;
use App\Benchmark\SpeedbenchBenchmarkProvider;
use PHPUnit\Framework\TestCase;

final class SpeedbenchBenchmarkProviderTest extends TestCase
{
    public function testUsesAliasAndLatestRunForPreferredContext(): void
    {
        $provider = $this->provider($this->measurements(), 'runtime-a');

        $result = $provider->findForModels(['runtime-a']);

        $benchmark = $result['runtime-a'];
        self::assertNotNull($benchmark);
        self::assertSame(42.5, $benchmark->decodeTps);
        self::assertSame('32k', $benchmark->context);
        self::assertSame(33000, $benchmark->promptTokens);
    }

    public function testFallsBackToSmallerContextWithExplicitLabel(): void
    {
        $provider = $this->provider($this->measurements(), 'runtime-a');

        $result = $provider->findForModels(['only-short', 'fallback-4k']);

        self::assertNotNull($result['only-short']);
        self::assertSame(15.0, $result['only-short']->decodeTps);
        self::assertSame('short', $result['only-short']->context);
        self::assertNotNull($result['fallback-4k']);
        self::assertSame(20.0, $result['fallback-4k']->decodeTps);
        self::assertSame('4k', $result['fallback-4k']->context);
    }

    public function testPrefers32kOverLargerContextMeasurement(): void
    {
        $provider = $this->provider($this->measurements(), 'runtime-a');

        $result = $provider->findForModels(['prefer-32k']);

        self::assertNotNull($result['prefer-32k']);
        self::assertSame(25.0, $result['prefer-32k']->decodeTps);
        self::assertSame('32k', $result['prefer-32k']->context);
    }

    public function testReturnsNullForUnknownOrAmbiguousModel(): void
    {
        $provider = $this->provider($this->measurements(), 'runtime-a');

        $result = $provider->findForModels(['missing-model', 'example-model']);

        self::assertNull($result['missing-model']);
        self::assertNull($result['example-model']);
    }

    public function testUnavailableSourceDoesNotThrowAndReturnsNulls(): void
    {
        $provider = new SpeedbenchBenchmarkProvider(
            new ThrowingBenchmarkMeasurementSource(),
            $this->aliasFile('runtime-a'),
        );

        $result = $provider->findForModels(['runtime-a', 'other-model']);

        self::assertSame(['runtime-a' => null, 'other-model' => null], $result);
    }

    public function testMissingAliasFileDoesNotThrow(): void
    {
        $provider = new SpeedbenchBenchmarkProvider(
            new FakeBenchmarkMeasurementSource($this->measurements()),
            '/nonexistent/bench_aliases.local.php',
        );

        $result = $provider->findForModels(['runtime-a']);

        self::assertNull($result['runtime-a']);
    }

    public function testLoadsExampleAliasesFile(): void
    {
        $provider = new SpeedbenchBenchmarkProvider(
            new FakeBenchmarkMeasurementSource($this->measurements()),
            dirname(__DIR__, 2).'/config/bench_aliases.example.php',
        );

        self::assertNull($provider->findForModels(['missing-model'])['missing-model']);
    }

    /**
     * @return list<BenchmarkMeasurement>
     */
    private function measurements(): array
    {
        return [
            new BenchmarkMeasurement(1, 'Example Model', 'ExampleFamily', 'Q4_K_M', 1, 'llama-server', '2026-01-01 10:00:00+00', '32k', 40.0, 32000),
            new BenchmarkMeasurement(1, 'Example Model', 'ExampleFamily', 'Q4_K_M', 2, 'llama-server', '2026-01-02 10:00:00+00', '32k', 42.5, 33000),
            new BenchmarkMeasurement(1, 'Example Model', 'ExampleFamily', 'Q4_K_M', 2, 'llama-server', '2026-01-02 10:00:00+00', 'short', 60.0, 80),
            new BenchmarkMeasurement(2, 'Example Model', 'ExampleFamily', 'Q8_0', 3, 'llama-server', '2026-01-03 10:00:00+00', '32k', 30.0, 33000),
            new BenchmarkMeasurement(3, 'Only Short', 'OnlyShortFamily', 'Q4_K_M', 4, 'maya', '2026-01-03 10:00:00+00', 'short', 15.0, 70),
            new BenchmarkMeasurement(4, 'Fallback 4k', 'Fallback4kFamily', 'Q4_K_M', 5, 'maya', '2026-01-03 10:00:00+00', '4k', 20.0, 4000),
            new BenchmarkMeasurement(5, 'Prefer 32k', 'Prefer32kFamily', 'Q4_K_M', 6, 'maya', '2026-01-03 10:00:00+00', '100k', 50.0, 100000),
            new BenchmarkMeasurement(5, 'Prefer 32k', 'Prefer32kFamily', 'Q4_K_M', 6, 'maya', '2026-01-03 10:00:00+00', '32k', 25.0, 33000),
        ];
    }

    /**
     * @param list<BenchmarkMeasurement> $measurements
     */
    private function provider(array $measurements, string $runtimeAlias): SpeedbenchBenchmarkProvider
    {
        return new SpeedbenchBenchmarkProvider(
            new FakeBenchmarkMeasurementSource($measurements),
            $this->aliasFile($runtimeAlias),
        );
    }

    private function aliasFile(string $runtimeAlias): string
    {
        $path = tempnam(sys_get_temp_dir(), 'bench_aliases_');
        if (false === $path) {
            throw new \RuntimeException('Cannot create temporary alias file.');
        }
        file_put_contents($path, '<?php return '.var_export([
            $runtimeAlias => ['name' => 'Example Model', 'quant' => 'Q4_K_M', 'engine' => 'llama-server'],
            'fallback-4k' => ['name' => 'Fallback 4k'],
            'prefer-32k' => ['name' => 'Prefer 32k'],
        ], true).';');

        return $path;
    }
}

final class FakeBenchmarkMeasurementSource implements BenchmarkMeasurementSourceInterface
{
    /**
     * @param list<BenchmarkMeasurement> $measurements
     */
    public function __construct(
        private readonly array $measurements,
    ) {
    }

    public function fetchMeasurements(): array
    {
        return $this->measurements;
    }
}

final class ThrowingBenchmarkMeasurementSource implements BenchmarkMeasurementSourceInterface
{
    public function fetchMeasurements(): array
    {
        throw new \RuntimeException('Postgres is unavailable');
    }
}
