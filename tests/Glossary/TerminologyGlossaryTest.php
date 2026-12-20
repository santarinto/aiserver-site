<?php

namespace App\Tests\Glossary;

use App\Dto\PeriodStats;
use App\Dto\SpeedFilter;
use App\Dto\SpeedModelRow;
use App\Dto\SpeedReport;
use App\Glossary\QuantDictionarySourceInterface;
use App\Glossary\TerminologyGlossary;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class TerminologyGlossaryTest extends TestCase
{
    public function testBuildsParameterQuantAndVisionTermsFromRowsAndDictionary(): void
    {
        $periods = [];
        foreach (SpeedReport::PERIODS as $period) {
            $periods[$period] = new PeriodStats(null, 0, 0);
        }

        $report = new SpeedReport(
            new DateTimeImmutable('2026-12-20 12:00:00', new DateTimeZone('UTC')),
            SpeedFilter::Agent,
            [
                new SpeedModelRow('qwen4-35b-a3b', $periods, null, 35.0, null, 'UD-Q4_K_XL', 'Qwen4', '35B-A3B'),
                new SpeedModelRow('nemotron', $periods, null, 120.0, null, 'IQ2_S', 'Nemotron-3.5', 'Super-VL-120B-A12B'),
                new SpeedModelRow('gpt-oss-20b', $periods, null, 20.0, null, 'MXFP4', 'gpt-oss', '20B'),
                new SpeedModelRow('custom-model', $periods, null, 1.0, null, 'CUSTOM_QUANT', 'Custom', '1B'),
            ],
        );

        $glossary = new TerminologyGlossary(new FakeQuantDictionarySource([
            'CUSTOM_QUANT' => 'Описание произвольного кванта из speedbench.quants.',
        ]));
        $result = $glossary->forReports($report);
        $lookup = $result['lookup'];

        self::assertSame(
            '35B — общее число параметров модели: 35 млрд.',
            $lookup['35B']['description'],
        );
        self::assertSame(
            'A3B — активные параметры на токен: 3 млрд.',
            $lookup['A3B']['description'],
        );
        self::assertSame(
            'VLM (VL) — vision-language model: модель обрабатывает текст и изображения.',
            $lookup['VLM']['description'],
        );
        self::assertStringContainsString('Unsloth Dynamic', $lookup['UD-Q4_K_XL']['description']);
        self::assertStringContainsString('Unsloth AI', $lookup['UD-Q4_K_XL']['description']);
        self::assertStringContainsString('Q — quantized', $lookup['UD-Q4_K_XL']['description']);
        self::assertStringContainsString('XL — extra large', $lookup['UD-Q4_K_XL']['description']);
        self::assertSame('https://unsloth.ai/', $lookup['UD-Q4_K_XL']['url']);
        self::assertSame('unsloth.ai (Unsloth AI)', $lookup['UD-Q4_K_XL']['url_label']);
        self::assertStringContainsString('i-quant', $lookup['IQ2_S']['description']);
        self::assertStringContainsString('importance matrix', $lookup['IQ2_S']['description']);
        self::assertStringContainsString('2 — номинально 2 бита на вес', $lookup['IQ2_S']['description']);
        self::assertStringContainsString('S — small', $lookup['IQ2_S']['description']);
        self::assertStringContainsString('2.74', $lookup['IQ2_S']['description']);
        self::assertStringContainsString('lookup table', $lookup['IQ2_S']['description']);
        self::assertSame(
            'https://github.com/ggml-org/llama.cpp/blob/master/tools/quantize/README.md',
            $lookup['IQ2_S']['url'],
        );
        self::assertStringContainsString('4-битный формат', $lookup['MXFP4']['description']);
        self::assertStringContainsString('E2M1', $lookup['MXFP4']['description']);
        self::assertArrayNotHasKey('url', $lookup['MXFP4']);
        self::assertSame(
            'Описание произвольного кванта из speedbench.quants.',
            $lookup['CUSTOM_QUANT']['description'],
        );
        self::assertSame('20B — общее число параметров модели: 20 млрд.', $lookup['20B']['description']);
        self::assertArrayHasKey('120B', $lookup);
        self::assertArrayHasKey('A12B', $lookup);
        self::assertCount(1, array_filter(
            $result['entries'],
            static fn (array $entry): bool => 'VLM' === $entry['key'],
        ));
        self::assertCount(1, array_filter(
            $result['entries'],
            static fn (array $entry): bool => '35B' === $entry['key'],
        ));
    }
}

final class FakeQuantDictionarySource implements QuantDictionarySourceInterface
{
    /**
     * @param array<string, string> $descriptions
     */
    public function __construct(
        private readonly array $descriptions = [],
    ) {
    }

    public function fetchQuantDescriptions(): array
    {
        return $this->descriptions;
    }
}
