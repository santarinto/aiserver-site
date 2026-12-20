<?php

namespace App\Tests\Service;

use App\Adapter\StatusApiAdapter;
use App\Adapter\V1HealthAdapter;
use App\Hardware\GpuProcess;
use App\Hardware\GpuProcessSourceInterface;
use App\Service\HardwareService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class HardwareServiceTest extends TestCase
{
    public function testBuildsHardwareSummaryAndSanitizesLargestProcess(): void
    {
        $service = $this->service(
            $this->statusFixture(),
            [
                new GpuProcess('/home/user/work/run/engine_pr43', 14646),
                new GpuProcess('/home/user/work/run/engine_pr43', 15094),
                new GpuProcess('/usr/bin/llama-server', 512),
            ],
        );

        $summary = $service->current();

        self::assertSame('2 × Quadro RTX 6000', $summary->gpusLabel);
        self::assertSame(20219.0, $summary->usedMiB);
        self::assertSame(46080.0, $summary->totalMiB);
        self::assertSame(25861.0, $summary->freeMiB);
        self::assertTrue($summary->hasVram());
        self::assertSame('19.7 ГиБ', $summary->formattedUsed());
        self::assertSame('45.0 ГиБ', $summary->formattedTotal());
        self::assertSame('25.3 ГиБ', $summary->formattedFree());
        self::assertSame('engine_pr43', $summary->largestName);
        self::assertSame(29740.0, $summary->largestUsedMiB);
        self::assertSame('29.0 ГиБ', $summary->formattedLargestUsed());
        self::assertStringNotContainsString('/home/', $summary->largestName);
    }

    public function testFallsBackToMainModelWithoutProcessData(): void
    {
        $service = $this->service($this->statusFixture(), []);

        $summary = $service->current();

        self::assertSame('qwen4-fast-sm75', $summary->largestName);
        self::assertSame(20219.0, $summary->largestUsedMiB);
    }

    public function testUnavailableSourcesDoNotThrow(): void
    {
        $httpClient = new MockHttpClient(static function (): MockResponse {
            throw new TransportException('Connection refused');
        });
        $service = new HardwareService(
            new StatusApiAdapter($httpClient, 'http://api.test'),
            new V1HealthAdapter($httpClient, 'http://api.test'),
            new FakeGpuProcessSource([new GpuProcess('/opt/engine', 1024)]),
            new ArrayAdapter(),
        );

        $summary = $service->current();

        self::assertNull($summary->gpusLabel);
        self::assertFalse($summary->hasVram());
        self::assertSame('—', $summary->formattedUsed());
        self::assertSame('engine', $summary->largestName);
        self::assertSame('1.0 ГиБ', $summary->formattedLargestUsed());
    }

    public function testUnknownEverythingReturnsDashes(): void
    {
        $httpClient = new MockHttpClient(static function (): MockResponse {
            throw new TransportException('Connection refused');
        });
        $service = new HardwareService(
            new StatusApiAdapter($httpClient, 'http://api.test'),
            new V1HealthAdapter($httpClient, 'http://api.test'),
            new FakeGpuProcessSource([], true),
            new ArrayAdapter(),
        );

        $summary = $service->current();

        self::assertNull($summary->gpusLabel);
        self::assertNull($summary->largestName);
        self::assertSame('—', $summary->formattedUsed());
        self::assertSame('—', $summary->formattedLargestUsed());
    }

    public function testFallsBackToMaintenanceWindowWhenModelIsMissingAndNvidiaSmiUnavailable(): void
    {
        $status = json_decode($this->statusFixture(), true, 512, \JSON_THROW_ON_ERROR);
        $status['model'] = null;
        $status['model_label'] = null;
        $health = json_decode((string) file_get_contents(__DIR__.'/../Fixtures/sources/v1_health.json'), true, 512, \JSON_THROW_ON_ERROR);
        $health['maintenance'] = ['global' => [
            'until' => (new \DateTimeImmutable('+1 hour'))->format(\DATE_ATOM),
            'reason' => 'internal-run-name',
            'client' => 'internal-client',
        ]];
        $responses = [
            new MockResponse(json_encode($status, \JSON_THROW_ON_ERROR), ['http_code' => 200]),
            new MockResponse(json_encode($health, \JSON_THROW_ON_ERROR), ['http_code' => 200]),
        ];
        $httpClient = new MockHttpClient(static function () use (&$responses): MockResponse {
            return array_shift($responses) ?? new MockResponse('{}', ['http_code' => 500]);
        });
        $service = new HardwareService(
            new StatusApiAdapter($httpClient, 'http://api.test'),
            new V1HealthAdapter($httpClient, 'http://api.test'),
            new FakeGpuProcessSource([]),
            new ArrayAdapter(),
        );

        $summary = $service->current();

        self::assertSame('Прогон или бенчмарк', $summary->largestName);
        self::assertSame(20219.0, $summary->largestUsedMiB);
        self::assertStringNotContainsString('internal', (string) $summary->largestName);
    }

    public function testCachesSummary(): void
    {
        $calls = 0;
        $payload = $this->statusFixture();
        $httpClient = new MockHttpClient(static function () use (&$calls, $payload): MockResponse {
            ++$calls;

            return new MockResponse($payload, ['http_code' => 200]);
        });
        $service = new HardwareService(
            new StatusApiAdapter($httpClient, 'http://api.test'),
            new V1HealthAdapter($httpClient, 'http://api.test'),
            new FakeGpuProcessSource([]),
            new ArrayAdapter(),
        );

        $first = $service->current();
        $second = $service->current();

        self::assertSame(1, $calls);
        self::assertEquals($first, $second);
    }

    /**
     * @param list<GpuProcess> $processes
     */
    private function service(string $statusPayload, array $processes): HardwareService
    {
        $httpClient = new MockHttpClient(new MockResponse($statusPayload, ['http_code' => 200]));

        return new HardwareService(
            new StatusApiAdapter($httpClient, 'http://api.test'),
            new V1HealthAdapter(new MockHttpClient(new MockResponse('{}', ['http_code' => 500])), 'http://api.test'),
            new FakeGpuProcessSource($processes),
            new ArrayAdapter(),
        );
    }

    private function statusFixture(): string
    {
        return (string) file_get_contents(__DIR__.'/../Fixtures/sources/status_api_qwen4.json');
    }
}

final class FakeGpuProcessSource implements GpuProcessSourceInterface
{
    /**
     * @param list<GpuProcess> $processes
     */
    public function __construct(
        private readonly array $processes,
        private readonly bool $fail = false,
    ) {
    }

    public function fetchProcesses(): array
    {
        if ($this->fail) {
            throw new \RuntimeException('nvidia-smi is unavailable');
        }

        return $this->processes;
    }
}
