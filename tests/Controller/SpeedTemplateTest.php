<?php

namespace App\Tests\Controller;

use App\Dto\HardwareSummary;
use App\Dto\PeriodStats;
use App\Dto\ServerStatus;
use App\Dto\SpeedFilter;
use App\Dto\SpeedModelRow;
use App\Dto\SpeedReport;
use DateTimeImmutable;
use DateTimeZone;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class SpeedTemplateTest extends KernelTestCase
{
    public function testBothTablesGroupOriginalAndQuantVariantsAndShowQuantColumn(): void
    {
        self::bootKernel();
        $twig = self::getContainer()->get('twig');

        $now = new DateTimeImmutable('2026-12-20 12:00:00', new DateTimeZone('UTC'));
        $html = $twig->render('speed/index.html.twig', [
            'server_status' => new ServerStatus(ServerStatus::UNKNOWN, 'Статус неизвестен'),
            'hardware' => new HardwareSummary(),
            'disk_models' => [],
            'glossary' => [
                'entries' => [
                    ['key' => 'VLM', 'label' => 'VLM', 'description' => 'vision-language model'],
                    [
                        'key' => 'Q4_K_M',
                        'label' => 'Q4_K_M',
                        'description' => 'K-квант 4 бит.',
                        'url' => 'https://github.com/ggml-org/llama.cpp/blob/master/tools/quantize/README.md',
                        'url_label' => 'llama.cpp: quantize',
                    ],
                ],
                'lookup' => [
                    'VLM' => ['key' => 'VLM', 'label' => 'VLM', 'description' => 'vision-language model'],
                    'Q4_K_M' => [
                        'key' => 'Q4_K_M',
                        'label' => 'Q4_K_M',
                        'description' => 'K-квант 4 бит.',
                        'url' => 'https://github.com/ggml-org/llama.cpp/blob/master/tools/quantize/README.md',
                        'url_label' => 'llama.cpp: quantize',
                    ],
                ],
            ],
            'tables' => [
                [
                    'key' => 'agent',
                    'title' => 'Агентская разработка',
                    'report' => new SpeedReport($now, SpeedFilter::Agent, $this->rows('agent')),
                ],
                [
                    'key' => 'chat',
                    'title' => 'Чат',
                    'report' => new SpeedReport($now, SpeedFilter::Chat, $this->rows('chat')),
                ],
            ],
            'periods' => SpeedReport::PERIODS,
            'period_labels' => [
                '1h' => '1 час',
                '24h' => '24 часа',
                '30d' => '30 дней',
                'all' => 'Всё время',
            ],
        ]);

        self::assertSame(2, substr_count($html, '<th scope="rowgroup" colspan="11">Agent-Base</th>')
            + substr_count($html, '<th scope="rowgroup" colspan="10">Chat-Base</th>'));
        self::assertSame(6, substr_count($html, 'data-label="Модификация"'));
        self::assertStringNotContainsString('<th scope="col">Квант</th>', $html);
        self::assertSame(6, substr_count($html, '<span class="modification-quant">'));
        self::assertStringContainsString('<abbr title="K-квант 4 бит.">Q4_K_M</abbr>', $html);
        self::assertStringContainsString('class="glossary-source" href="https://github.com/ggml-org/llama.cpp/blob/master/tools/quantize/README.md"', $html);
        self::assertStringContainsString('id="glossary-title"', $html);
        self::assertStringContainsString('vision-language model', $html);
        self::assertStringNotContainsString('data-label="Квант"', $html);
        foreach (['agent-original', 'agent-q4', 'agent-q8', 'chat-original', 'chat-q4', 'chat-q8'] as $model) {
            self::assertStringContainsString('<span class="model-name">'.$model.'</span>', $html);
        }
        self::assertStringContainsString('class="leader leader--all has-most-requests"', $html);
        self::assertStringContainsString('leader-trophy', $html);
        self::assertStringNotContainsString('leader-badge', $html);
        self::assertStringNotContainsString('Больше всего запросов', $html);
        self::assertStringNotContainsString('leader--24h', $html);

        $agent = strpos($html, 'id="speed-agent-title"');
        $legend = strpos($html, 'id="legend-title"');
        $glossary = strpos($html, 'id="glossary-title"');
        $chat = strpos($html, 'id="speed-chat-title"');
        self::assertNotFalse($agent);
        self::assertNotFalse($legend);
        self::assertNotFalse($glossary);
        self::assertNotFalse($chat);
        self::assertTrue($agent < $legend && $legend < $glossary && $glossary < $chat);
        self::assertStringContainsString('Лидер скорости за всё время', $html);
        self::assertStringContainsString('Лидер скорости за 24 часа', $html);
        self::assertStringNotContainsString('Зелёный квадратик', $html);
        self::assertStringNotContainsString('Синий квадратик', $html);
    }

    public function testHighlightsOnlyAgentLeadersWithPriorityAndAccessibleLabels(): void
    {
        self::bootKernel();
        $twig = self::getContainer()->get('twig');

        $now = new DateTimeImmutable('2026-12-20 12:00:00', new DateTimeZone('UTC'));
        $rows = [
            $this->row('fast-24h', 400.0, 300.0, 5),
            $this->row('fast-all', 200.0, 500.0, 10),
            $this->row('many-requests', 100.0, 150.0, 50),
        ];

        $html = $twig->render('speed/index.html.twig', [
            'server_status' => new ServerStatus(ServerStatus::UNKNOWN, 'Статус неизвестен'),
            'hardware' => new HardwareSummary(),
            'disk_models' => [],
            'tables' => [
                [
                    'key' => 'agent',
                    'title' => 'Агентская разработка',
                    'report' => new SpeedReport($now, SpeedFilter::Agent, $rows),
                ],
                [
                    'key' => 'chat',
                    'title' => 'Чат',
                    'report' => new SpeedReport($now, SpeedFilter::Chat, $rows),
                ],
            ],
            'periods' => SpeedReport::PERIODS,
            'period_labels' => [
                '1h' => '1 час',
                '24h' => '24 часа',
                '30d' => '30 дней',
                'all' => 'Всё время',
            ],
        ]);

        self::assertStringContainsString('class="leader leader--24h"', $html);
        self::assertStringContainsString('class="has-most-requests"', $html);
        self::assertStringContainsString('class="leader leader--all"', $html);
        self::assertStringNotContainsString('leader-badge', $html);
        self::assertStringNotContainsString('Больше всего запросов', $html);
        self::assertStringContainsString('leader-icon--trophy', $html);
        self::assertStringContainsString('role="img" aria-label="Лидер по числу запросов"', $html);
        self::assertStringContainsString('Лидер скорости за всё время', $html);
        self::assertStringContainsString('Лидер скорости за 24 часа', $html);
        self::assertStringContainsString('Лидер по числу запросов', $html);
        self::assertStringNotContainsString('Зелёный квадратик', $html);
        self::assertStringNotContainsString('Синий квадратик', $html);
        self::assertStringNotContainsString('Жёлтый кубок', $html);
    }

    private function row(string $model, float $decode24h, float $decodeAll, int $requests): SpeedModelRow
    {
        $periods = [];
        foreach (SpeedReport::PERIODS as $period) {
            $periods[$period] = match ($period) {
                '24h' => new PeriodStats($decode24h, 1, (int) $decode24h),
                'all' => new PeriodStats($decodeAll, $requests, (int) $decodeAll * $requests),
                default => new PeriodStats(null, 0, 0),
            };
        }

        return new SpeedModelRow($model, $periods);
    }

    /**
     * @return list<SpeedModelRow>
     */
    private function rows(string $prefix): array
    {
        $periods = [];
        foreach (SpeedReport::PERIODS as $period) {
            $periods[$period] = new PeriodStats(100.0, 1, 100);
        }

        $base = 'agent' === $prefix ? 'Agent-Base' : 'Chat-Base';

        return [
            new SpeedModelRow($prefix.'-original', $periods, null, 35.0, null, 'Оригинал', $base),
            new SpeedModelRow($prefix.'-q4', $periods, null, 35.0, null, 'Q4_K_M', $base),
            new SpeedModelRow($prefix.'-q8', $periods, null, 35.0, null, 'Q8_0', $base),
        ];
    }
}
