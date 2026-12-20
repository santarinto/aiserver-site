<?php

namespace App\Tests\Service;

use App\Adapter\V1HealthAdapter;
use App\Dto\ServerStatus;
use App\Service\ServerStatusService;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ServerStatusServiceTest extends TestCase
{
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable('2026-12-20 12:00:00', new DateTimeZone('UTC'));
    }

    public function testAvailableWhenHealthIsOkAndChatReady(): void
    {
        $service = $this->service($this->jsonFixture('v1_health.json'));

        $status = $service->current($this->now);

        self::assertSame(ServerStatus::AVAILABLE, $status->state);
        self::assertSame('Сервер доступен', $status->label);
        self::assertTrue($status->isAvailable());
    }

    public function testUnavailableWhenHealthIsDegradedAndChatFailed(): void
    {
        $service = $this->service($this->jsonFixture('v1_health_degraded.json'));

        $status = $service->current($this->now);

        self::assertSame(ServerStatus::UNAVAILABLE, $status->state);
        self::assertSame('Сервер недоступен', $status->label);
    }

    public function testBusyWhenGlobalMaintenanceWindowIsOpen(): void
    {
        $data = $this->fixtureData('v1_health.json');
        $data['maintenance'] = ['global' => [
            'until' => '2026-12-20T13:00:00Z',
            'reason' => 'internal-run-name-must-not-leak',
            'opened_at' => '2026-12-20T11:00:00Z',
            'client' => 'internal-client',
            'pid' => 123,
            'in_flight' => 0,
        ]];
        $payload = json_encode($data, \JSON_THROW_ON_ERROR);

        $status = $this->service($payload)->current($this->now);

        self::assertSame(ServerStatus::BUSY, $status->state);
        self::assertSame('Сервер занят', $status->label);
        self::assertStringContainsString('прогон или бенчмарк', $status->detail);
        self::assertStringContainsString('16:00 МСК', $status->detail);
        self::assertStringNotContainsString('internal-run-name-must-not-leak', $status->detail);
        self::assertStringNotContainsString('internal-client', $status->detail);
    }

    public function testExpiredMaintenanceWindowIsIgnored(): void
    {
        $data = $this->fixtureData('v1_health.json');
        $data['maintenance'] = ['global' => [
            'until' => '2026-12-20T11:00:00Z',
            'reason' => 'past run',
            'opened_at' => '2026-12-20T10:00:00Z',
        ]];

        $status = $this->service(json_encode($data, \JSON_THROW_ON_ERROR))->current($this->now);

        self::assertSame(ServerStatus::AVAILABLE, $status->state);
    }

    public function testUnknownWhenSourceIsUnavailable(): void
    {
        $httpClient = new MockHttpClient(static function (): MockResponse {
            throw new TransportException('Connection refused');
        });
        $service = new ServerStatusService(new V1HealthAdapter($httpClient, 'http://api.test'), new ArrayAdapter());

        $status = $service->current($this->now);

        self::assertSame(ServerStatus::UNKNOWN, $status->state);
        self::assertSame('Статус неизвестен', $status->label);
        self::assertStringNotContainsString('Connection refused', $status->detail);
    }

    public function testCachesResult(): void
    {
        $calls = 0;
        $payload = $this->jsonFixture('v1_health.json');
        $httpClient = new MockHttpClient(static function () use (&$calls, $payload): MockResponse {
            ++$calls;

            return new MockResponse($payload, ['http_code' => 200]);
        });
        $service = new ServerStatusService(new V1HealthAdapter($httpClient, 'http://api.test'), new ArrayAdapter());

        $first = $service->current($this->now);
        $second = $service->current($this->now);

        self::assertSame(1, $calls);
        self::assertEquals($first, $second);
    }

    private function service(string $payload): ServerStatusService
    {
        $httpClient = new MockHttpClient(new MockResponse($payload, ['http_code' => 200]));

        return new ServerStatusService(new V1HealthAdapter($httpClient, 'http://api.test'), new ArrayAdapter());
    }

    private function jsonFixture(string $fixture): string
    {
        return (string) file_get_contents(__DIR__.'/../Fixtures/sources/'.$fixture);
    }

    /**
     * @return array<string, mixed>
     */
    private function fixtureData(string $fixture): array
    {
        $data = json_decode($this->jsonFixture($fixture), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }
}
