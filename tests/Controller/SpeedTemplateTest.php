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
                    ['key' => 'Q4_K_M', 'label' => 'Q4_K_M', 'description' => 'K-квант 4 бит.'],
                ],
                'lookup' => [
                    'VLM' => ['key' => 'VLM', 'label' => 'VLM', 'description' => 'vision-language model'],
                    'Q4_K_M' => ['key' => 'Q4_K_M', 'label' => 'Q4_K_M', 'description' => 'K-квант 4 бит.'],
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
        self::assertStringContainsString('id="glossary-title"', $html);
        self::assertStringContainsString('vision-language model', $html);
        self::assertStringNotContainsString('data-label="Квант"', $html);
        foreach (['agent-original', 'agent-q4', 'agent-q8', 'chat-original', 'chat-q4', 'chat-q8'] as $model) {
            self::assertStringContainsString('<th scope="row">'.$model.'</th>', $html);
        }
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
