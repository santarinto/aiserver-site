<?php

namespace App\Disk;

use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Throwable;

final class PostgresDiskModelRegistrySource implements DiskModelRegistrySourceInterface
{
    public const string MODELS_SQL = <<<'SQL'
SELECT name,
       total_params_b,
       engine,
       path,
       staging_path
FROM speedbench.models
WHERE name IS NOT NULL
  AND name <> ''
ORDER BY id
SQL;

    public function __construct(
        #[Autowire('%env(BENCH_DATABASE_URL)%')]
        private readonly string $dsn = '',
    ) {
    }

    public function fetchEntries(): array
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
                    throw new RuntimeException('Disk model registry query failed.');
                }
                $entries = [];
                while (false !== ($row = pg_fetch_assoc($result))) {
                    $name = trim((string) ($row['name'] ?? ''));
                    if ('' === $name) {
                        continue;
                    }
                    $keys = $this->keys($name, $row['path'] ?? null, $row['staging_path'] ?? null);
                    if ([] === $keys) {
                        continue;
                    }
                    $params = $row['total_params_b'] ?? null;
                    $engine = $row['engine'] ?? null;
                    $entries[] = new DiskModelRegistryEntry(
                        $name,
                        is_numeric($params) && (float) $params > 0 ? (float) $params : null,
                        is_string($engine) && '' !== trim($engine) ? trim($engine) : null,
                        $keys,
                    );
                }

                return $entries;
            } finally {
                @pg_close($connection);
            }
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @return list<string>
     */
    private function keys(string $name, mixed $path, mixed $stagingPath): array
    {
        $keys = [strtolower($name)];
        foreach ([$path, $stagingPath] as $raw) {
            if (!is_string($raw) || '' === trim($raw)) {
                continue;
            }
            foreach (explode('/', $raw) as $segment) {
                $segment = strtolower(trim($segment));
                if ('' !== $segment) {
                    $keys[] = $segment;
                }
            }
        }

        return array_values(array_unique($keys));
    }
}
