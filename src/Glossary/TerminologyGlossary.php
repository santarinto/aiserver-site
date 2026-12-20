<?php

namespace App\Glossary;

use App\Dto\SpeedReport;

final class TerminologyGlossary
{
    private const array QUANT_FALLBACKS = [
        'Q2_K_S' => 'K-квант 2 бит, вариант S (малый размер блока).',
        'Q3_K_XL' => 'K-квант 3 бит, вариант XL (самый большой размер блока).',
        'Q4_K_M' => 'K-квант 4 бит.',
        'Q4_K_XL' => 'K-квант 4 бит, вариант XL (самый большой размер блока).',
        'Q5_K_XL' => 'K-квант 5 бит, вариант XL (самый большой размер блока).',
        'Q6_K' => 'K-квант 6 бит.',
        'Q6_K_XL' => 'K-квант 6 бит, вариант XL (самый большой размер блока).',
        'Q8_0' => '8 бит.',
        'IQ2_S' => 'i-quant 2 бит, вариант S.',
        'IQ3_S' => 'i-quant 3 бит, вариант S.',
        'UD-IQ1_S' => 'Unsloth Dynamic i-quant 1 бит, вариант S.',
        'UD-Q2_K_XL' => 'Unsloth Dynamic K-квант 2 бит, вариант XL (самый большой размер блока).',
        'UD-Q4_K_M' => 'Unsloth Dynamic K-квант 4 бит, вариант M (средний размер блока).',
        'UD-Q4_K_XL' => 'Unsloth Dynamic K-квант 4 бит, вариант XL (самый большой размер блока).',
        'UD-Q4_K_XL+LOOP4' => 'Unsloth Dynamic K-квант 4 бит, вариант XL, суффикс loop4.',
        'UD-Q5_K_XL' => 'Unsloth Dynamic K-квант 5 бит, вариант XL (самый большой размер блока).',
        'UD-Q6_K' => 'Unsloth Dynamic K-квант 6 бит.',
        'UD-Q6_K_XL' => 'Unsloth Dynamic K-квант 6 бит, вариант XL (самый большой размер блока).',
        'MXFP4' => '4-битный формат с микроскейлингом (OCP MX): блок из 32 значений E2M1 с общим масштабом; используется в gpt-oss.',
        'ОРИГИНАЛ' => 'Полноразмерные веса без квантования (BF16/F16/F32).',
    ];

    /**
     * @var array<string, string>|null
     */
    private ?array $quantDescriptions = null;

    public function __construct(
        private readonly QuantDictionarySourceInterface $quants,
    ) {
    }

    /**
     * @return array{entries: list<array{key: string, label: string, description: string}>, lookup: array<string, array{key: string, label: string, description: string}>}
     */
    public function forReports(SpeedReport ...$reports): array
    {
        $entries = [];
        $add = static function (string $key, string $description) use (&$entries): void {
            if (!isset($entries[$key])) {
                $entries[$key] = [
                    'key' => $key,
                    'label' => $key,
                    'description' => $description,
                ];
            }
        };

        $add('VLM', 'VLM (VL) — vision-language model: модель обрабатывает текст и изображения.');

        foreach ($reports as $report) {
            foreach ($report->models as $row) {
                foreach ($row->modificationLabelParts() as $part) {
                    $term = $part['term'];
                    if (null === $term) {
                        continue;
                    }
                    $description = $this->describeParameterTerm($term);
                    if (null !== $description) {
                        $add($term, $description);
                    }
                }

                $quantKey = $row->quantGlossaryKey();
                if (null !== $quantKey) {
                    $description = $this->describeQuant($quantKey);
                    if (null !== $description) {
                        $add($quantKey, $description);
                    }
                }
            }
        }

        return [
            'entries' => array_values($entries),
            'lookup' => $entries,
        ];
    }

    private function describeParameterTerm(string $term): ?string
    {
        if ('VLM' === $term) {
            return 'VLM (VL) — vision-language model: модель обрабатывает текст и изображения.';
        }

        if (1 === preg_match('/^A(\d+(?:\.\d+)?)B$/', $term, $matches)) {
            return sprintf('%s — активные параметры на токен: %s млрд.', $term, $matches[1]);
        }

        if (1 === preg_match('/^(\d+(?:\.\d+)?)B$/', $term, $matches)) {
            return sprintf('%s — общее число параметров модели: %s млрд.', $term, $matches[1]);
        }

        return null;
    }

    private function describeQuant(string $key): ?string
    {
        $descriptions = $this->quantDescriptions();
        if (isset($descriptions[$key]) && '' !== trim($descriptions[$key])) {
            return trim($descriptions[$key]);
        }

        return self::QUANT_FALLBACKS[$key] ?? null;
    }

    /**
     * @return array<string, string>
     */
    private function quantDescriptions(): array
    {
        if (null !== $this->quantDescriptions) {
            return $this->quantDescriptions;
        }

        return $this->quantDescriptions = $this->quants->fetchQuantDescriptions();
    }
}
