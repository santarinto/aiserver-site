<?php

namespace App\Service;

use App\Classification\EngineLabelResolver;
use App\Disk\DiskDirectorySourceInterface;
use App\Disk\DiskModelRegistryEntry;
use App\Disk\DiskModelRegistrySourceInterface;
use App\Dto\DiskModelRow;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Throwable;

final class DiskModelsService
{
    public const int CACHE_TTL_SECONDS = 900;
    private const string CACHE_KEY = 'disk_models_summary_v2';

    /**
     * @var array<string, array<string, mixed>>
     */
    private array $mapping = [];

    public function __construct(
        private readonly DiskDirectorySourceInterface $directories,
        private readonly DiskModelRegistrySourceInterface $registry,
        private readonly EngineLabelResolver $engines,
        private readonly CacheItemPoolInterface $cache,
        #[Autowire('%env(DISK_MODELS_MAPPING_FILE)%')]
        private readonly string $mappingFile = 'config/disk_models.example.php',
    ) {
    }

    /**
     * @return list<DiskModelRow>
     */
    public function current(): array
    {
        $mappingPath = $this->mappingPath();
        $cacheKey = self::CACHE_KEY.'_'.md5($mappingPath.':'.(@filemtime($mappingPath) ?: 0));
        $item = $this->cache->getItem($cacheKey);
        if ($item->isHit()) {
            $cached = $item->get();
            if (is_array($cached)) {
                $rows = [];
                foreach ($cached as $raw) {
                    if (is_array($raw)) {
                        $rows[] = DiskModelRow::fromArray($raw);
                    }
                }

                return $rows;
            }
        }

        try {
            $directories = $this->directories->fetchDirectories();
        } catch (Throwable) {
            $directories = [];
        }

        try {
            $registry = $this->registryIndex($this->registry->fetchEntries());
        } catch (Throwable) {
            $registry = [];
        }

        $mapping = $this->mapping();

        $rows = [];
        foreach ($directories as $directory) {
            $key = strtolower($directory->name);
            $override = $mapping[$directory->name] ?? $mapping[$key] ?? null;
            if (is_array($override) && true === ($override['hidden'] ?? false)) {
                continue;
            }
            $entry = $registry[$key] ?? null;
            if (null === $entry && null === $override) {
                continue;
            }

            $name = is_array($override) && is_string($override['name'] ?? null)
                ? $override['name']
                : ($entry?->name ?? $directory->name);

            $params = null;
            if (is_array($override) && is_numeric($override['params_b'] ?? null)) {
                $params = (float) $override['params_b'];
            } elseif (null !== $entry?->paramsB) {
                $params = $entry->paramsB;
            } else {
                $params = $this->parseParams($name.' '.$directory->name);
            }

            $engine = null;
            if (is_array($override) && is_string($override['engine'] ?? null) && '' !== trim($override['engine'])) {
                $engine = $this->engines->mappingLabel($override['engine']);
            } elseif (null !== $entry?->engine) {
                $engine = $this->engines->label($entry->engine);
            }

            $vision = is_array($override) && is_bool($override['vision'] ?? null)
                ? $override['vision']
                : $directory->hasVisionFiles;

            $rows[] = new DiskModelRow(
                $name,
                $params,
                $engine,
                $directory->sizeBytes,
                $vision,
            );
        }

        usort($rows, static function (DiskModelRow $a, DiskModelRow $b): int {
            $bySize = $b->sizeBytes <=> $a->sizeBytes;
            if (0 !== $bySize) {
                return $bySize;
            }

            return strcmp($a->name, $b->name);
        });

        $payload = array_map(static fn (DiskModelRow $row): array => $row->toArray(), $rows);
        $item->set($payload)->expiresAfter(self::CACHE_TTL_SECONDS);
        try {
            $this->cache->save($item);
        } catch (Throwable) {
            // A cache failure must not hide the disk list for this request.
        }

        return $rows;
    }

    /**
     * @param list<DiskModelRegistryEntry> $entries
     *
     * @return array<string, DiskModelRegistryEntry>
     */
    private function registryIndex(array $entries): array
    {
        $index = [];
        foreach ($entries as $entry) {
            foreach ($entry->keys as $key) {
                $index[$key] ??= $entry;
            }
        }

        return $index;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function mapping(): array
    {
        if ([] !== $this->mapping) {
            return $this->mapping;
        }

        $path = $this->mappingPath();
        if (!is_file($path) || !is_readable($path)) {
            return [];
        }

        try {
            $raw = require $path;
        } catch (Throwable) {
            return [];
        }
        if (!is_array($raw)) {
            return [];
        }

        $validated = [];
        foreach ($raw as $directory => $entry) {
            if (!is_string($directory) || '' === trim($directory) || !is_array($entry)) {
                continue;
            }
            $item = [];
            if (is_string($entry['name'] ?? null) && '' !== trim($entry['name'])) {
                $item['name'] = trim($entry['name']);
            }
            if (is_numeric($entry['params_b'] ?? null) && (float) $entry['params_b'] > 0) {
                $item['params_b'] = (float) $entry['params_b'];
            }
            if (is_string($entry['engine'] ?? null) && '' !== trim($entry['engine'])) {
                $item['engine'] = trim($entry['engine']);
            }
            if (is_bool($entry['vision'] ?? null)) {
                $item['vision'] = $entry['vision'];
            }
            if (is_bool($entry['hidden'] ?? null)) {
                $item['hidden'] = $entry['hidden'];
            }
            $validated[$directory] = $item;
        }

        return $this->mapping = $validated;
    }

    private function mappingPath(): string
    {
        $path = $this->mappingFile;
        if (!str_starts_with($path, '/')) {
            $path = dirname(__DIR__, 2).'/'.ltrim($path, '/');
        }

        return $path;
    }

    private function parseParams(string $value): ?float
    {
        if (1 === preg_match('/(?<![a-z0-9.])(\d+(?:\.\d+)?)b(?![a-z0-9])/i', $value, $matches)) {
            $parsed = (float) $matches[1];

            return $parsed > 0 ? $parsed : null;
        }

        return null;
    }
}
