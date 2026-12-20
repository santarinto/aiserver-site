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
    public function testBothTablesShowVisibleFamilyHeadersAndIndentedShortVariantLabels(): void
    {
        self::bootKernel();
        $twig = self::getContainer()->get('twig');

        $now = new DateTimeImmutable('2026-12-20 12:00:00', new DateTimeZone('UTC'));
        $html = $twig->render('speed/index.html.twig', [
            'server_status' => new ServerStatus(ServerStatus::UNKNOWN, 'Статус неизвестен'),
            'hardware' => new HardwareSummary(),
            'disk_models' => [],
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

        self::assertSame(2, substr_count($html, '>Qwen4</th>'));
        self::assertSame(1, substr_count($html, '<th scope="rowgroup" colspan="11">Qwen4</th>'));
        self::assertSame(1, substr_count($html, '<th scope="rowgroup" colspan="10">Qwen4</th>'));
        self::assertStringNotContainsString('Qwen4-35B-A3B</th>', $html);
        self::assertSame(1, substr_count($html, 'title="qwen4-35b-a3b-vllm"'));
        self::assertSame(2, substr_count($html, 'data-model-id="qwen4-fast-sm75">35B-A3B · Fast SM75<'));
        self::assertStringContainsString('data-model-id="qwen4-35b-a3b-vllm">35B-A3B · vLLM<', $html);
        self::assertSame(2, substr_count($html, 'data-model-id="qwen4-35b-a3b">35B-A3B<'));
        self::assertSame(6, substr_count($html, '<tr class="model-variant">'));
        self::assertStringContainsString('data-model-id="other-model">—<', $html);
        self::assertSame(6, substr_count($html, 'data-label="Квант">'));
        self::assertStringContainsString('padding-left: 2rem', (string) file_get_contents(__DIR__.'/../../public/styles/app.css'));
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

        if ('agent' === $prefix) {
            return [
                new SpeedModelRow('qwen4-35b-a3b', $periods, null, 35.0, null, 'UD-Q4_K_M', 'Qwen4', '35B-A3B'),
                new SpeedModelRow('qwen4-35b-a3b-vllm', $periods, null, 35.0, null, null, 'Qwen4', '35B-A3B · vLLM'),
                new SpeedModelRow('qwen4-fast-sm75', $periods, null, 35.0, null, null, 'Qwen4', '35B-A3B · Fast SM75'),
            ];
        }

        return [
            new SpeedModelRow('qwen4-35b-a3b', $periods, null, 35.0, null, 'UD-Q4_K_M', 'Qwen4', '35B-A3B'),
            new SpeedModelRow('qwen4-fast-sm75', $periods, null, 35.0, null, null, 'Qwen4', '35B-A3B · Fast SM75'),
            new SpeedModelRow('other-model', $periods, null, 9.0, null, 'Q8_0', 'other-model', null),
        ];
    }
}
