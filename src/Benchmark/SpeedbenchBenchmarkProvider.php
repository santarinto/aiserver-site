<?php

namespace App\Benchmark;

use App\Dto\BenchmarkTest;
use InvalidArgumentException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Throwable;

final class SpeedbenchBenchmarkProvider implements BenchmarkProviderInterface
{
    private const array BUCKET_PRIORITY = ['32k', '100k', '16k', '4k', 'short'];

    /**
     * @var array<string, array{name?: string, quant?: string, engine?: string}>|null
     */
    private ?array $aliases = null;

    public function __construct(
        private readonly BenchmarkMeasurementSourceInterface $source,
        #[Autowire('%env(BENCH_ALIASES_FILE)%')]
        private readonly string $aliasesFile = 'config/bench_aliases.example.php',
    ) {
    }

    public function findForModels(array $models): array
    {
        $result = array_fill_keys($models, null);
        if ([] === $models) {
            return $result;
        }

        try {
            $measurements = $this->source->fetchMeasurements();
            if ([] === $measurements) {
                return $result;
            }

            $aliases = $this->aliases();
            $byModel = $this->groupMeasurements($measurements);

            foreach ($models as $model) {
                $result[$model] = $this->matchModel($model, $byModel, $aliases);
            }
        } catch (Throwable) {
            return $result;
        }

        return $result;
    }

    /**
     * @param list<BenchmarkMeasurement> $measurements
     *
     * @return array<int, array{id: int, name: string, family: string, quant: string, runs: array<int, array{run_id: int, engine: string, started_at: string, buckets: array<string, array{decode_tps: float, prompt_tokens: ?int}>}>}>
     */
    private function groupMeasurements(array $measurements): array
    {
        $byModel = [];
        foreach ($measurements as $measurement) {
            if (!isset($byModel[$measurement->modelId])) {
                $byModel[$measurement->modelId] = [
                    'id' => $measurement->modelId,
                    'name' => $measurement->modelName,
                    'family' => $measurement->family,
                    'quant' => $measurement->quant,
                    'runs' => [],
                ];
            }

            $byModel[$measurement->modelId]['runs'][$measurement->runId] ??= [
                'run_id' => $measurement->runId,
                'engine' => $measurement->engine,
                'started_at' => $measurement->startedAt,
                'buckets' => [],
            ];
            $byModel[$measurement->modelId]['runs'][$measurement->runId]['buckets'][$measurement->bucket] = [
                'decode_tps' => round($measurement->decodeTps, 1),
                'prompt_tokens' => $measurement->promptTokens,
            ];
        }

        return $byModel;
    }

    /**
     * @param array<int, array{id: int, name: string, family: string, quant: string, runs: array<int, array{run_id: int, engine: string, started_at: string, buckets: array<string, array{decode_tps: float, prompt_tokens: ?int}>}>}> $byModel
     * @param array<string, array{name?: string, quant?: string, engine?: string}> $aliases
     */
    private function matchModel(string $model, array $byModel, array $aliases): ?BenchmarkTest
    {
        $alias = $aliases[$model] ?? null;
        $matches = [];

        if (is_array($alias)) {
            foreach ($byModel as $candidate) {
                if (isset($alias['name']) && !$this->equals($alias['name'], $candidate['name'])) {
                    continue;
                }
                if (isset($alias['quant']) && !$this->equals($alias['quant'], $candidate['quant'])) {
                    continue;
                }
                if (isset($alias['engine'])) {
                    $hasEngine = false;
                    foreach ($candidate['runs'] as $run) {
                        if ($this->equals($alias['engine'], $run['engine'])) {
                            $hasEngine = true;
                            break;
                        }
                    }
                    if (!$hasEngine) {
                        continue;
                    }
                }
                $matches[] = $candidate;
            }
        } else {
            $key = $this->normalize($model);
            foreach ($byModel as $candidate) {
                if ($this->normalize($candidate['name']) === $key || $this->normalize($candidate['family']) === $key) {
                    $matches[] = $candidate;
                }
            }
            if (count($matches) > 1) {
                return null;
            }
        }

        if ([] === $matches) {
            return null;
        }

        $candidate = $matches[0];
        $allowedEngines = null;
        if (is_array($alias) && isset($alias['engine'])) {
            $allowedEngines = $alias['engine'];
        }

        foreach (self::BUCKET_PRIORITY as $bucket) {
            $bestRun = null;
            foreach ($candidate['runs'] as $run) {
                if (null !== $allowedEngines && !$this->equals($allowedEngines, $run['engine'])) {
                    continue;
                }
                if (!isset($run['buckets'][$bucket])) {
                    continue;
                }
                if (null === $bestRun || $this->isNewer($run, $bestRun)) {
                    $bestRun = $run;
                }
            }

            if (null !== $bestRun) {
                $stats = $bestRun['buckets'][$bucket];

                return new BenchmarkTest(
                    decodeTps: $stats['decode_tps'],
                    context: $bucket,
                    promptTokens: $stats['prompt_tokens'],
                );
            }
        }

        return null;
    }

    /**
     * @param array{run_id: int, engine: string, started_at: string} $a
     * @param array{run_id: int, engine: string, started_at: string} $b
     */
    private function isNewer(array $a, array $b): bool
    {
        $timeA = strtotime($a['started_at']) ?: 0;
        $timeB = strtotime($b['started_at']) ?: 0;

        return $timeA !== $timeB ? $timeA > $timeB : $a['run_id'] > $b['run_id'];
    }

    private function equals(string $left, string $right): bool
    {
        return 0 === strcasecmp(trim($left), trim($right));
    }

    private function normalize(string $value): string
    {
        return strtolower((string) preg_replace('/[^a-z0-9]+/i', '', $value));
    }

    /**
     * @return array<string, array{name?: string, quant?: string, engine?: string}>
     */
    private function aliases(): array
    {
        if (null !== $this->aliases) {
            return $this->aliases;
        }

        $path = $this->aliasesFile;
        if (!str_starts_with($path, '/')) {
            $path = dirname(__DIR__, 2).'/'.ltrim($path, '/');
        }
        if (!is_file($path) || !is_readable($path)) {
            throw new InvalidArgumentException('Benchmark aliases file is not readable.');
        }

        $aliases = require $path;
        if (!is_array($aliases)) {
            throw new InvalidArgumentException('Benchmark aliases file must return an array.');
        }

        $validated = [];
        foreach ($aliases as $model => $alias) {
            if (!is_string($model) || '' === $model || !is_array($alias)) {
                throw new InvalidArgumentException('Benchmark alias must map model names to arrays.');
            }
            $entry = [];
            foreach (['name', 'quant', 'engine'] as $key) {
                if (isset($alias[$key])) {
                    if (!is_string($alias[$key]) || '' === trim($alias[$key])) {
                        throw new InvalidArgumentException(sprintf('Benchmark alias "%s" must be a non-empty string.', $key));
                    }
                    $entry[$key] = $alias[$key];
                }
            }
            if ([] === $entry) {
                throw new InvalidArgumentException('Benchmark alias must contain at least one selector.');
            }
            $validated[$model] = $entry;
        }

        return $this->aliases = $validated;
    }
}
