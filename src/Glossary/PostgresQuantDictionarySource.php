<?php

namespace App\Glossary;

use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Throwable;

final class PostgresQuantDictionarySource implements QuantDictionarySourceInterface
{
    public const string QUANTS_SQL = <<<'SQL'
SELECT name,
       bits,
       quant_type,
       description_ru
FROM speedbench.quants
ORDER BY id
SQL;

    public function __construct(
        #[Autowire('%env(BENCH_DATABASE_URL)%')]
        private readonly string $dsn = '',
    ) {
    }

    public function fetchQuantDescriptions(): array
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
                $result = @pg_query($connection, self::QUANTS_SQL);
                if (false === $result) {
                    throw new RuntimeException('Quant dictionary query failed.');
                }

                $descriptions = [];
                while (false !== ($row = pg_fetch_assoc($result))) {
                    $name = $row['name'] ?? null;
                    if (!is_string($name) || '' === trim($name)) {
                        continue;
                    }

                    $description = trim((string) ($row['description_ru'] ?? ''));
                    if ('' === $description) {
                        $bits = $row['bits'] ?? null;
                        $type = $row['quant_type'] ?? null;
                        if (is_numeric($bits) && is_string($type) && '' !== trim($type)) {
                            $description = sprintf('%s, %d бит.', trim($type), (int) $bits);
                        }
                    }
                    if ('' === $description) {
                        continue;
                    }

                    $key = function_exists('mb_strtoupper')
                        ? mb_strtoupper(trim($name))
                        : strtoupper(trim($name));
                    $descriptions[$key] = $description;
                }

                return $descriptions;
            } finally {
                @pg_close($connection);
            }
        } catch (Throwable) {
            return [];
        }
    }
}
