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
            ],
        );

        $glossary = new TerminologyGlossary(new FakeQuantDictionarySource([
            'UD-Q4_K_XL' => 'Unsloth Dynamic K-квант 4 бит, вариант XL из справочника.',
            'IQ2_S' => 'i-quant 2 бит, вариант S из справочника.',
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
        self::assertSame(
            'Unsloth Dynamic K-квант 4 бит, вариант XL из справочника.',
            $lookup['UD-Q4_K_XL']['description'],
        );
        self::assertSame(
            'i-quant 2 бит, вариант S из справочника.',
            $lookup['IQ2_S']['description'],
        );
        self::assertStringContainsString('4-битный формат', $lookup['MXFP4']['description']);
        self::assertStringContainsString('E2M1', $lookup['MXFP4']['description']);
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
