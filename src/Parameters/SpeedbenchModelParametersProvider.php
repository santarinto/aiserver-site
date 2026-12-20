<?php

namespace App\Parameters;

use InvalidArgumentException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Throwable;

final class SpeedbenchModelParametersProvider implements ModelParametersProviderInterface, ModelMetadataProviderInterface
{
    /**
     * @var list<ModelMetadata>|null
     */
    private ?array $metadata = null;

    /**
     * @var array<string, array{name?: string, quant?: string, engine?: string}>|null
     */
    private ?array $aliases = null;

    /**
     * @var array<string, float>|null
     */
    private ?array $localMapping = null;

    private const array VARIANT_SUFFIXES = ['-unsloth-ud', '-fast-sm75', '-vllm', '-24gb', '-ud'];

    public function __construct(
        private readonly ModelMetadataSourceInterface $source,
        #[Autowire('%env(BENCH_ALIASES_FILE)%')]
        private readonly string $aliasesFile = 'config/bench_aliases.example.php',
        #[Autowire('%env(MODEL_PARAMS_FILE)%')]
        private readonly string $mappingFile = 'config/model_params.example.php',
    ) {
    }

    public function findForModels(array $models): array
    {
        $result = array_fill_keys($models, null);
        if ([] === $models) {
            return $result;
        }

        try {
            $mapping = $this->mapping();
        } catch (Throwable) {
            $mapping = [];
        }

        try {
            $metadata = $this->metadata();
        } catch (Throwable) {
            $metadata = [];
        }

        try {
            $aliases = $this->aliases();
        } catch (Throwable) {
            $aliases = [];
        }

        foreach ($models as $model) {
            if (isset($mapping[$model])) {
                $result[$model] = $mapping[$model];
                continue;
            }

            $result[$model] = $this->fromMetadata($model, $metadata, $aliases) ?? $this->parseName($model);
        }

        return $result;
    }

    public function findMetadataForModels(array $models): array
    {
        $result = array_fill_keys($models, null);
        if ([] === $models) {
            return $result;
        }

        try {
            $metadata = $this->metadata();
        } catch (Throwable) {
            $metadata = [];
        }

        try {
            $aliases = $this->aliases();
        } catch (Throwable) {
            $aliases = [];
        }

        foreach ($models as $model) {
            $result[$model] = $this->matchMetadata($model, $metadata, $aliases);
        }

        return $result;
    }

    public function findBaseModelsForModels(array $models): array
    {
        $result = [];
        if ([] === $models) {
            return $result;
        }

        try {
            $metadata = $this->metadata();
        } catch (Throwable) {
            $metadata = [];
        }

        try {
            $aliases = $this->aliases();
        } catch (Throwable) {
            $aliases = [];
        }

        $nameBases = [];
        $familyBases = [];
        foreach ($metadata as $candidate) {
            $base = $this->baseFromMetadata($candidate);
            $baseKey = $this->normalize($base);
            if ('' !== $baseKey) {
                $nameBases[$baseKey] ??= $base;
            }
            $familyKey = $this->normalize($candidate->family);
            if ('' !== $familyKey) {
                $familyBases[$familyKey][$base] = ($familyBases[$familyKey][$base] ?? 0) + 1;
            }
        }

        $aliasBases = [];
        foreach (array_keys($aliases) as $runtimeModel) {
            $matched = $this->matchMetadata($runtimeModel, $metadata, $aliases);
            if (null !== $matched) {
                $aliasBases[$runtimeModel] = $this->baseFromMetadata($matched);
            }
        }

        foreach ($models as $model) {
            if (isset($aliasBases[$model])) {
                $result[$model] = $aliasBases[$model];
                continue;
            }

            $matched = $this->matchMetadata($model, $metadata, $aliases);
            if (null !== $matched) {
                $result[$model] = $this->baseFromMetadata($matched);
                continue;
            }

            $candidate = $this->stripVariantSuffix($model);
            if (isset($aliasBases[$candidate])) {
                $result[$model] = $aliasBases[$candidate];
                continue;
            }

            $familyKey = $this->normalize($candidate);
            if ('' !== $familyKey && isset($familyBases[$familyKey])) {
                $result[$model] = $this->dominantBase($familyBases[$familyKey]);
                continue;
            }

            $candidateKey = $this->normalize($candidate);
            if ('' !== $candidateKey && isset($nameBases[$candidateKey])) {
                $result[$model] = $nameBases[$candidateKey];
                continue;
            }

            $result[$model] = $candidate;
        }

        return $result;
    }

    private function baseFromMetadata(ModelMetadata $metadata): string
    {
        $family = trim($metadata->family);
        if ('' !== $family) {
            $name = trim($metadata->name);
            if (1 === preg_match('/^'.preg_quote($family, '/').'(\d+(?:\.\d+)?)/iu', $name, $matches)) {
                return $family.$matches[1];
            }

            return $family;
        }

        $name = trim($metadata->name);
        if ('' === $name) {
            return trim($metadata->family);
        }

        $quant = trim($metadata->quant);
        if ('' !== $quant) {
            $name = (string) preg_replace('/\b'.preg_quote($quant, '/').'\b/iu', ' ', $name);
        }
        $name = (string) preg_replace('/\bMaya-[A-Za-z0-9_-]+\b/i', ' ', $name);
        $name = (string) preg_replace('/\b(?:llama\.cpp|llama-server|llama)\b/i', ' ', $name);
        $name = trim((string) preg_replace('/\s+/', ' ', $name));

        return '' === $name ? trim($metadata->family) : $name;
    }

    private function stripVariantSuffix(string $model): string
    {
        $value = trim($model);
        $original = $value;
        do {
            $before = $value;
            foreach (self::VARIANT_SUFFIXES as $suffix) {
                if (strlen($value) > strlen($suffix) && str_ends_with(strtolower($value), $suffix)) {
                    $value = substr($value, 0, -strlen($suffix));
                    break;
                }
            }
        } while ($value !== $before);

        return '' === $value ? $original : $value;
    }

    /**
     * @param array<string, int> $bases
     */
    private function dominantBase(array $bases): string
    {
        arsort($bases);

        return (string) array_key_first($bases);
    }

    /**
     * @param list<ModelMetadata> $metadata
     * @param array<string, array{name?: string, quant?: string, engine?: string}> $aliases
     */
    private function fromMetadata(string $model, array $metadata, array $aliases): ?float
    {
        return $this->matchMetadata($model, $metadata, $aliases)?->paramsB;
    }

    /**
     * @param list<ModelMetadata> $metadata
     * @param array<string, array{name?: string, quant?: string, engine?: string}> $aliases
     */
    private function matchMetadata(string $model, array $metadata, array $aliases): ?ModelMetadata
    {
        if ([] === $metadata) {
            return null;
        }

        $alias = $aliases[$model] ?? null;
        $matches = [];

        if (is_array($alias)) {
            foreach ($metadata as $candidate) {
                if (isset($alias['name']) && !$this->equals($alias['name'], $candidate->name)) {
                    continue;
                }
                if (isset($alias['quant']) && !$this->equals($alias['quant'], $candidate->quant)) {
                    continue;
                }
                if (isset($alias['engine']) && !$this->equals($alias['engine'], $candidate->engine)) {
                    continue;
                }
                $matches[] = $candidate;
            }
        } else {
            $key = $this->normalize($model);
            foreach ($metadata as $candidate) {
                if ($this->normalize($candidate->name) === $key || $this->normalize($candidate->family) === $key) {
                    $matches[] = $candidate;
                }
            }
        }

        if (1 !== count($matches)) {
            return null;
        }

        return $matches[0];
    }

    private function parseName(string $model): ?float
    {
        if (1 === preg_match('/(?<![a-z0-9.])(\d+(?:\.\d+)?)b(?![a-z0-9])/i', $model, $matches)) {
            $value = (float) $matches[1];

            return $value > 0 ? $value : null;
        }

        return null;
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
     * @return list<ModelMetadata>
     */
    private function metadata(): array
    {
        if (null !== $this->metadata) {
            return $this->metadata;
        }

        return $this->metadata = $this->source->fetchModels();
    }

    /**
     * @return array<string, array{name?: string, quant?: string, engine?: string}>
     */
    private function aliases(): array
    {
        if (null !== $this->aliases) {
            return $this->aliases;
        }

        $path = $this->resolvePath($this->aliasesFile);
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
                continue;
            }
            $entry = [];
            foreach (['name', 'quant', 'engine'] as $key) {
                if (isset($alias[$key]) && is_string($alias[$key]) && '' !== trim($alias[$key])) {
                    $entry[$key] = $alias[$key];
                }
            }
            if ([] !== $entry) {
                $validated[$model] = $entry;
            }
        }

        return $this->aliases = $validated;
    }

    /**
     * @return array<string, float>
     */
    private function mapping(): array
    {
        if (null !== $this->localMapping) {
            return $this->localMapping;
        }

        $path = $this->resolvePath($this->mappingFile);
        if (!is_file($path) || !is_readable($path)) {
            throw new InvalidArgumentException('Model parameters mapping file is not readable.');
        }

        $mapping = require $path;
        if (!is_array($mapping)) {
            throw new InvalidArgumentException('Model parameters mapping file must return an array.');
        }

        $validated = [];
        foreach ($mapping as $model => $paramsB) {
            if (!is_string($model) || '' === $model || !is_numeric($paramsB) || (float) $paramsB <= 0) {
                continue;
            }
            $validated[$model] = (float) $paramsB;
        }

        return $this->localMapping = $validated;
    }

    private function resolvePath(string $path): string
    {
        if (!str_starts_with($path, '/')) {
            $path = dirname(__DIR__, 2).'/'.ltrim($path, '/');
        }

        return $path;
    }
}
