<?php

namespace App\ModelFamilies;

use Throwable;

final class DictionaryModelFamilyResolver implements ModelFamilyResolverInterface
{
    /**
     * @var array<string, array<string, array{family: string, label: ?string}>>|null
     */
    private ?array $aliases = null;

    public function __construct(
        private readonly ModelFamilyDictionarySourceInterface $source,
    ) {
    }

    public function resolveModelFamilies(array $sourcesByModel): array
    {
        $result = array_fill_keys(array_keys($sourcesByModel), null);
        if ([] === $sourcesByModel) {
            return $result;
        }

        try {
            $aliases = $this->aliases();
        } catch (Throwable) {
            $aliases = [];
        }

        foreach ($sourcesByModel as $model => $sources) {
            /** @var array<string, list<?string>> $families */
            $families = [];
            foreach ($sources as $source) {
                $entry = $aliases[$source][$model] ?? null;
                if (!is_array($entry)) {
                    continue;
                }
                $family = $entry['family'] ?? null;
                if (!is_string($family) || '' === trim($family)) {
                    continue;
                }
                $label = $entry['label'] ?? null;
                $families[trim($family)][] = is_string($label) && '' !== trim($label) ? trim($label) : null;
            }

            if (1 !== count($families)) {
                continue;
            }

            $family = (string) array_key_first($families);
            $labels = array_values(array_unique(array_filter($families[$family], static fn (?string $label): bool => null !== $label)));
            $result[$model] = new ModelFamilyMatch($family, 1 === count($labels) ? $labels[0] : null);
        }

        return $result;
    }

    /**
     * @return array<string, array<string, array{family: string, label: ?string}>>
     */
    private function aliases(): array
    {
        if (null !== $this->aliases) {
            return $this->aliases;
        }

        return $this->aliases = $this->source->fetchAliases();
    }
}
