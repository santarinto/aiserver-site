<?php

namespace App\ModelFamilies;

use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Throwable;

final class PostgresModelFamilyDictionarySource implements ModelFamilyDictionarySourceInterface
{
    public const string ALIASES_SQL = <<<'SQL'
SELECT a.source,
       a.source_id,
       f.name AS base_name,
       a.label
FROM public.model_family_aliases a
JOIN public.model_families f ON f.id = a.family_id
ORDER BY a.source, a.source_id
SQL;

    public function __construct(
        #[Autowire('%env(BENCH_DATABASE_URL)%')]
        private readonly string $dsn = '',
    ) {
    }

    public function fetchAliases(): array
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
                $result = @pg_query($connection, self::ALIASES_SQL);
                if (false === $result) {
                    throw new RuntimeException('Model family dictionary query failed.');
                }

                $aliases = [];
                while (false !== ($row = pg_fetch_assoc($result))) {
                    $source = $row['source'] ?? null;
                    $sourceId = $row['source_id'] ?? null;
                    $baseName = $row['base_name'] ?? null;
                    if (!is_string($source) || '' === trim($source)
                        || !is_string($sourceId) || '' === trim($sourceId)
                        || !is_string($baseName) || '' === trim($baseName)) {
                        continue;
                    }
                    $label = $row['label'] ?? null;
                    $aliases[trim($source)][trim($sourceId)] = [
                        'family' => trim($baseName),
                        'label' => is_string($label) && '' !== trim($label) ? trim($label) : null,
                    ];
                }

                return $aliases;
            } finally {
                @pg_close($connection);
            }
        } catch (Throwable) {
            return [];
        }
    }
}
