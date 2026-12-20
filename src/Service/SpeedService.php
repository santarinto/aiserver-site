<?php

namespace App\Service;

use App\Benchmark\BenchmarkProviderInterface;
use App\Classification\ClientClassifier;
use App\Classification\EngineLabelResolver;
use App\Classification\TrafficClass;
use App\Dto\PeriodStats;
use App\Dto\SnapshotError;
use App\Dto\SpeedFilter;
use App\Dto\SpeedModelRow;
use App\Dto\SpeedReport;
use App\Parameters\ModelParametersProviderInterface;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Cache\CacheItemPoolInterface;
use Throwable;

final class SpeedService
{
    public const int CACHE_TTL_SECONDS = 60;

    public function __construct(
        private readonly SpeedRepositoryInterface $repository,
        private readonly ClientClassifier $classifier,
        private readonly CacheItemPoolInterface $cache,
        private readonly BenchmarkProviderInterface $benchmarks,
        private readonly ModelParametersProviderInterface $parameters,
        private readonly EngineLabelResolver $engines,
    ) {
    }

    public function report(SpeedFilter $filter, ?DateTimeImmutable $now = null): SpeedReport
    {
        $now = ($now ?? new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('UTC'));

        $cacheKey = 'inference_speed_'.$filter->value;
        $item = $this->cache->getItem($cacheKey);
        if ($item->isHit()) {
            $cached = $item->get();
            if (is_array($cached)) {
                try {
                    return SpeedReport::fromArray($cached);
                } catch (Throwable) {
                    // A malformed cache entry is ignored and rebuilt below.
                }
            }
        }

        $result = $this->repository->fetchSamples();
        if (!$result->ok) {
            return new SpeedReport(
                generatedAt: $now,
                filter: $filter,
                models: [],
                errors: [new SnapshotError(
                    'clickhouse',
                    $result->errorMessage ?? 'ClickHouse query failed',
                    $result->errorCode,
                )],
                ok: false,
            );
        }

        $report = $this->aggregate($now, $filter, $result->samples);

        $item->set($report->jsonSerialize())->expiresAfter(self::CACHE_TTL_SECONDS);
        $this->cache->save($item);

        return $report;
    }

    /**
     * @param list<\App\Dto\InferenceSample> $samples
     */
    private function aggregate(DateTimeImmutable $now, SpeedFilter $filter, array $samples): SpeedReport
    {
        $bounds = [
            '1h' => $now->getTimestamp() - 3600,
            '24h' => $now->getTimestamp() - 86400,
            '30d' => $now->getTimestamp() - 30 * 86400,
            'all' => null,
        ];

        /** @var array<string, array<string, array{requests: int, tokens: float, seconds: float}>> $accumulators */
        $accumulators = [];

        /** @var array<string, array<string, int>> $engineCounts */
        $engineCounts = [];

        foreach ($samples as $sample) {
            $class = $this->classifier->classify($sample->client, $sample->source);
            if (TrafficClass::Ignore === $class) {
                continue;
            }
            if (SpeedFilter::Agent === $filter && TrafficClass::Agent !== $class) {
                continue;
            }
            if (SpeedFilter::Chat === $filter && TrafficClass::Chat !== $class) {
                continue;
            }
            if ('' === $sample->model) {
                continue;
            }

            if (!isset($accumulators[$sample->model])) {
                $accumulators[$sample->model] = array_fill_keys(
                    SpeedReport::PERIODS,
                    ['requests' => 0, 'tokens' => 0.0, 'seconds' => 0.0],
                );
            }

            if (null !== $sample->engine && '' !== trim($sample->engine)) {
                $slug = trim($sample->engine);
                $engineCounts[$sample->model][$slug] = ($engineCounts[$sample->model][$slug] ?? 0) + 1;
            }

            $timestamp = $sample->timestamp->getTimestamp();
            foreach ($bounds as $period => $bound) {
                if (null !== $bound && $timestamp < $bound) {
                    continue;
                }

                ++$accumulators[$sample->model][$period]['requests'];
                $accumulators[$sample->model][$period]['tokens'] += $sample->tokens;
                $accumulators[$sample->model][$period]['seconds'] += $sample->decodeSeconds;
            }
        }

        $models = [];
        foreach ($accumulators as $model => $periodsAcc) {
            $periods = [];
            foreach (SpeedReport::PERIODS as $period) {
                $acc = $periodsAcc[$period];
                $decodeTps = $acc['requests'] > 0 && $acc['seconds'] > 0
                    ? round($acc['tokens'] / $acc['seconds'], 2)
                    : null;
                $periods[$period] = new PeriodStats(
                    decodeTps: $decodeTps,
                    requests: $acc['requests'],
                    tokens: (int) round($acc['tokens']),
                );
            }
            $models[] = ['model' => (string) $model, 'periods' => $periods];
        }

        usort($models, static function (array $a, array $b): int {
            $byTokens = $b['periods']['all']->tokens <=> $a['periods']['all']->tokens;
            if (0 !== $byTokens) {
                return $byTokens;
            }

            $byRequests = $b['periods']['all']->requests <=> $a['periods']['all']->requests;
            if (0 !== $byRequests) {
                return $byRequests;
            }

            return strcmp($a['model'], $b['model']);
        });

        $modelNames = array_column($models, 'model');
        try {
            $benchmarks = $this->benchmarks->findForModels($modelNames);
        } catch (Throwable) {
            $benchmarks = [];
        }

        try {
            $parameters = $this->parameters->findForModels($modelNames);
        } catch (Throwable) {
            $parameters = [];
        }

        $rows = [];
        foreach ($models as $item) {
            $counts = $engineCounts[$item['model']] ?? [];
            arsort($counts);
            $rawEngine = [] === $counts ? null : (string) array_key_first($counts);

            $rows[] = new SpeedModelRow(
                $item['model'],
                $item['periods'],
                $benchmarks[$item['model']] ?? null,
                $parameters[$item['model']] ?? null,
                $this->engines->label($rawEngine),
            );
        }

        return new SpeedReport($now, $filter, $rows);
    }
}
