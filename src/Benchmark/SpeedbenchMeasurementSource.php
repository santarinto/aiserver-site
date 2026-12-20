<?php

namespace App\Benchmark;

use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Throwable;

final class SpeedbenchMeasurementSource implements BenchmarkMeasurementSourceInterface
{
    public const string MEASUREMENTS_SQL = <<<'SQL'
SELECT m.id AS model_id,
       m.name AS model_name,
       m.family AS family,
       m.quant AS quant,
       r.id AS run_id,
       r.engine AS engine,
       r.started_at AS started_at,
       p.bucket AS bucket,
       percentile_cont(0.5) WITHIN GROUP (ORDER BY pr.decode_tps) AS decode_tps,
       max(pr.prompt_tokens) AS prompt_tokens
FROM speedbench.runs r
JOIN speedbench.models m ON m.id = r.model_id
JOIN speedbench.prompt_results pr ON pr.run_id = r.id
JOIN speedbench.prompts p ON p.id = pr.prompt_id
WHERE r.status = 'done'
  AND pr.decode_tps IS NOT NULL
  AND pr.decode_tps > 0
  AND pr.repeat_no > 0
  AND (pr.error IS NULL OR pr.error = '')
GROUP BY m.id, m.name, m.family, m.quant, r.id, r.engine, r.started_at, p.bucket
ORDER BY m.id, r.started_at, r.id, p.bucket
SQL;

    public function __construct(
        #[Autowire('%env(BENCH_DATABASE_URL)%')]
        private readonly string $dsn = '',
    ) {
    }

    public function fetchMeasurements(): array
    {
        if ('' === trim($this->dsn) || !function_exists('pg_connect')) {
            return [];
        }

        try {
            $dsn = $this->dsn;
            if (!str_contains($dsn, 'connect_timeout=')) {
                $dsn .= (str_contains($dsn, '?') ? '&' : '?').'connect_timeout=2';
            }

            $connection = @pg_connect($dsn, PGSQL_CONNECT_FORCE_NEW);
            if (false === $connection) {
                return [];
            }

            try {
                $result = @pg_query($connection, self::MEASUREMENTS_SQL);
                if (false === $result) {
                    throw new RuntimeException('Benchmark query failed.');
                }

                $measurements = [];
                while (false !== ($row = pg_fetch_assoc($result))) {
                    $decodeTps = $row['decode_tps'] ?? null;
                    if (!is_numeric($decodeTps) || (float) $decodeTps <= 0) {
                        continue;
                    }

                    $measurements[] = new BenchmarkMeasurement(
                        modelId: (int) $row['model_id'],
                        modelName: (string) $row['model_name'],
                        family: (string) ($row['family'] ?? ''),
                        quant: (string) ($row['quant'] ?? ''),
                        runId: (int) $row['run_id'],
                        engine: (string) ($row['engine'] ?? ''),
                        startedAt: (string) $row['started_at'],
                        bucket: (string) $row['bucket'],
                        decodeTps: (float) $decodeTps,
                        promptTokens: is_numeric($row['prompt_tokens'] ?? null) ? (int) $row['prompt_tokens'] : null,
                    );
                }

                return $measurements;
            } finally {
                @pg_close($connection);
            }
        } catch (Throwable) {
            return [];
        }
    }
}
