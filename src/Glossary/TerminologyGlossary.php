<?php

namespace App\Glossary;

use App\Dto\SpeedReport;

final class TerminologyGlossary
{
    private const string LLAMA_QUANTIZE_URL = 'https://github.com/ggml-org/llama.cpp/blob/master/tools/quantize/README.md';
    private const string UNSLOTH_URL = 'https://unsloth.ai/';
    private const string UNSLOTH_DYNAMIC_DESCRIPTION = 'UD — Unsloth Dynamic: метод динамического квантования Unsloth AI, при котором разные слои и тензоры получают разную разрядность (важным слоям оставляют больше бит).';

    private const array QUANT_DETAILS = [
        'Q2_K_S' => 'Q — quantized (квантование), 2 — номинально 2 бита на вес, K — семейство k-quant llama.cpp (блочное квантование), S — small, малый вариант микса блоков. С метаданными реально около 2.97 бита на вес.',
        'Q2_K_XL' => 'Q — quantized (квантование), 2 — номинально 2 бита на вес, K — семейство k-quant llama.cpp, XL — extra large, самый большой вариант блока/микса (точнее, но медленнее).',
        'Q3_K_XL' => 'Q — quantized (квантование), 3 — номинально 3 бита на вес, K — семейство k-quant llama.cpp, XL — extra large, самый большой вариант блока/микса (точнее, но медленнее). Меньше бит на вес означает меньший размер модели и обычно ниже точность.',
        'Q4_K_M' => 'Q — quantized (квантование), 4 — номинально 4 бита на вес (в среднем по блоку; у BF16 16 бит), K — семейство k-quant llama.cpp, M — medium, средний вариант микса блоков. С метаданными реально около 4.89 бита на вес.',
        'Q4_K_XL' => 'Q — quantized (квантование), 4 — номинально 4 бита на вес, K — семейство k-quant llama.cpp, XL — extra large, самый большой вариант блока/микса (точнее, но медленнее).',
        'Q5_K_XL' => 'Q — quantized (квантование), 5 — номинально 5 бит на вес, K — семейство k-quant llama.cpp, XL — extra large, самый большой вариант блока/микса (точнее, но медленнее).',
        'Q6_K' => 'Q — quantized (квантование), 6 — номинально 6 бит на вес, K — семейство k-quant llama.cpp. С метаданными реально около 6.56 бита на вес.',
        'Q6_K_XL' => 'Q — quantized (квантование), 6 — номинально 6 бит на вес, K — семейство k-quant llama.cpp, XL — extra large, самый большой вариант блока/микса (точнее, но медленнее).',
        'Q8_0' => 'Q — quantized (квантование), 8 — 8 бит на вес, _0 — базовый legacy-квант llama.cpp (не K- и не i-quant), простая блочная схема. С метаданными реально около 8.50 бита на вес.',
        'IQ1_S' => 'IQ — i-quant (importance-matrix): I — матрица важности (importance matrix), Q — quantized, 1 — номинально 1 бит на вес, S — small, малый вариант блока. i-quant использует таблицы кодов (lookup table) и матрицу важности.',
        'IQ2_S' => 'IQ — i-quant (importance-matrix): I — матрица важности (importance matrix), Q — quantized, 2 — номинально 2 бита на вес (сильное сжатие; у BF16 16 бит), S — small, малый вариант блока. i-quant использует таблицы кодов (lookup table) и матрицу важности (imatrix); с метаданными реально около 2.74 бита на вес.',
        'IQ3_S' => 'IQ — i-quant (importance-matrix): I — матрица важности (importance matrix), Q — quantized, 3 — номинально 3 бита на вес, S — small, малый вариант блока. i-quant использует таблицы кодов (lookup table) и матрицу важности (imatrix); с метаданными реально около 3.66 бита на вес.',
        'MXFP4' => 'MXFP4 — 4-битный формат с микроскейлингом OCP MX (не k-quant и не i-quant): блок из 32 значений E2M1 с общим масштабом E8M0; применяется в gpt-oss.',
        'ОРИГИНАЛ' => 'Полноразмерные веса без квантования (BF16/F16/F32): максимальная точность и самый большой размер.',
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
     * @return array{entries: list<array{key: string, label: string, description: string, url?: string, url_label?: string}>, lookup: array<string, array{key: string, label: string, description: string, url?: string, url_label?: string}>}
     */
    public function forReports(SpeedReport ...$reports): array
    {
        $entries = [];
        $add = static function (string $key, string $description, ?string $url = null, ?string $urlLabel = null) use (&$entries): void {
            if (!isset($entries[$key])) {
                $entry = [
                    'key' => $key,
                    'label' => $key,
                    'description' => $description,
                ];
                if (null !== $url && '' !== $url) {
                    $entry['url'] = $url;
                    $entry['url_label'] = $urlLabel ?? $url;
                }
                $entries[$key] = $entry;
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
                    $quant = $this->describeQuant($quantKey);
                    if (null !== $quant) {
                        $add($quantKey, $quant['description'], $quant['url'] ?? null, $quant['url_label'] ?? null);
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

    /**
     * @return array{description: string, url?: string, url_label?: string}|null
     */
    private function describeQuant(string $key): ?array
    {
        if (str_starts_with($key, 'UD-')) {
            $rest = substr($key, 3);
            $suffix = null;
            if (str_contains($rest, '+')) {
                [$rest, $suffix] = explode('+', $rest, 2);
            }

            $base = self::QUANT_DETAILS[$rest] ?? null;
            if (null === $base) {
                $database = $this->databaseDescription($rest);
                $base = null !== $database
                    ? $database
                    : 'базовый квант '.$rest.' из справочника speedbench.quants.';
            }

            $description = self::UNSLOTH_DYNAMIC_DESCRIPTION.' '.$base;
            if (null !== $suffix && '' !== $suffix) {
                $description .= ' Суффикс +'.strtolower($suffix).': проверенного пояснения в открытых источниках нет.';
            }

            return [
                'description' => $description,
                'url' => self::UNSLOTH_URL,
                'url_label' => 'unsloth.ai (Unsloth AI)',
            ];
        }

        if (isset(self::QUANT_DETAILS[$key])) {
            $entry = ['description' => self::QUANT_DETAILS[$key]];
            if (!in_array($key, ['MXFP4', 'ОРИГИНАЛ'], true)) {
                $entry['url'] = self::LLAMA_QUANTIZE_URL;
                $entry['url_label'] = 'llama.cpp: quantize';
            }

            return $entry;
        }

        $database = $this->databaseDescription($key);

        return null !== $database ? ['description' => $database] : null;
    }

    private function databaseDescription(string $key): ?string
    {
        $descriptions = $this->quantDescriptions();
        if (isset($descriptions[$key]) && '' !== trim($descriptions[$key])) {
            return trim($descriptions[$key]);
        }

        return null;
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
