<?php

namespace App\Service;

use App\ClickHouse\ClickHouseClient;
use App\Dto\InferenceSample;
use App\Dto\SpeedSamplesResult;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

final class ClickHouseSpeedRepository implements SpeedRepositoryInterface
{
    public const string SAMPLES_SQL = <<<'SQL'
SELECT 'stats_requests' AS source,
       toUnixTimestamp(ts) AS ts,
       model AS model,
       client AS client,
       engine AS engine,
       ifNull(model_quant, '') AS model_quant,
       toFloat64(completion_tokens) AS tokens,
       toFloat64(completion_tokens) / toFloat64(decode_tps) AS decode_seconds
FROM stats.requests
WHERE status IN ('ok', '200')
  AND decode_tps IS NOT NULL
  AND decode_tps > 0
  AND completion_tokens IS NOT NULL
  AND completion_tokens > 0
  AND model != ''
UNION ALL
SELECT 'chat_history' AS source,
       toUnixTimestamp(created_at) AS ts,
       model_name AS model,
       client AS client,
       '' AS engine,
       ifNull(model_quant, '') AS model_quant,
       toFloat64(predicted_n) AS tokens,
       toFloat64(predicted_ms) / 1000.0 AS decode_seconds
FROM localmind.chat_history
WHERE tokens_per_sec IS NOT NULL
  AND tokens_per_sec > 0
  AND predicted_n IS NOT NULL
  AND predicted_n >= 32
  AND predicted_ms IS NOT NULL
  AND predicted_ms > 0
  AND model_name IS NOT NULL
  AND model_name != ''
SQL;

    public function __construct(
        private readonly ClickHouseClient $clickHouseClient,
    ) {
    }

    public function fetchSamples(): SpeedSamplesResult
    {
        $result = $this->clickHouseClient->select(self::SAMPLES_SQL);
        if (!$result->ok) {
            return SpeedSamplesResult::failure(
                $result->errorCode ?? 'clickhouse_error',
                $result->errorMessage ?? 'ClickHouse query failed',
            );
        }

        try {
            $samples = [];
            foreach ($result->rows as $row) {
                $source = $row['source'] ?? null;
                $timestamp = $row['ts'] ?? null;
                $model = $row['model'] ?? null;
                $tokens = $row['tokens'] ?? null;
                $decodeSeconds = $row['decode_seconds'] ?? null;

                if (!is_string($source) || !in_array($source, ['stats_requests', 'chat_history'], true)) {
                    throw new \InvalidArgumentException('Unknown sample source.');
                }
                if (!is_numeric($timestamp) || !is_string($model) || '' === $model) {
                    throw new \InvalidArgumentException('Invalid sample identity.');
                }
                if (!is_numeric($tokens) || !is_numeric($decodeSeconds) || (float) $tokens <= 0 || (float) $decodeSeconds <= 0) {
                    throw new \InvalidArgumentException('Invalid sample metrics.');
                }

                $client = array_key_exists('client', $row) && null !== $row['client'] ? (string) $row['client'] : null;
                $engine = array_key_exists('engine', $row) && is_string($row['engine']) && '' !== trim($row['engine'])
                    ? trim($row['engine'])
                    : null;
                $modelQuant = array_key_exists('model_quant', $row) && is_string($row['model_quant']) && '' !== trim($row['model_quant'])
                    ? trim($row['model_quant'])
                    : null;
                $samples[] = new InferenceSample(
                    source: $source,
                    timestamp: (new DateTimeImmutable('@'.(int) $timestamp))->setTimezone(new DateTimeZone('UTC')),
                    model: $model,
                    client: $client,
                    tokens: (float) $tokens,
                    decodeSeconds: (float) $decodeSeconds,
                    engine: $engine,
                    modelQuant: $modelQuant,
                );
            }
        } catch (Throwable) {
            return SpeedSamplesResult::failure('invalid_response', 'ClickHouse returned unexpected rows');
        }

        return SpeedSamplesResult::ok($samples);
    }
}
