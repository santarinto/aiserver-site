<?php

namespace App\Parameters;

use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Throwable;

final class SpeedbenchModelMetadataSource implements ModelMetadataSourceInterface
{
    public const string MODELS_SQL = <<<'SQL'
SELECT name,
       family,
       quant,
       engine,
       total_params_b,
       active_params_b
FROM speedbench.models
WHERE total_params_b IS NOT NULL
  AND total_params_b > 0
ORDER BY id
SQL;

    public function __construct(
        #[Autowire('%env(BENCH_DATABASE_URL)%')]
        private readonly string $dsn = '',
    ) {
    }

    public function fetchModels(): array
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
                $result = @pg_query($connection, self::MODELS_SQL);
                if (false === $result) {
                    throw new RuntimeException('Model metadata query failed.');
                }

                $models = [];
                while (false !== ($row = pg_fetch_assoc($result))) {
                    $paramsB = $row['total_params_b'] ?? null;
                    $name = $row['name'] ?? null;
                    if (!is_string($name) || '' === trim($name) || !is_numeric($paramsB) || (float) $paramsB <= 0) {
                        continue;
                    }

                    $activeParamsB = $row['active_params_b'] ?? null;

                    $models[] = new ModelMetadata(
                        name: $name,
                        family: (string) ($row['family'] ?? ''),
                        quant: (string) ($row['quant'] ?? ''),
                        engine: (string) ($row['engine'] ?? ''),
                        paramsB: (float) $paramsB,
                        activeParamsB: is_numeric($activeParamsB) && (float) $activeParamsB > 0
                            ? (float) $activeParamsB
                            : null,
                    );
                }

                return $models;
            } finally {
                @pg_close($connection);
            }
        } catch (Throwable) {
            return [];
        }
    }
}
