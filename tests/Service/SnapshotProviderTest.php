<?php

namespace App\Tests\Service;

use App\Adapter\BenchApiAdapter;
use App\Adapter\StatusApiAdapter;
use App\Adapter\V1HealthAdapter;
use App\Adapter\V1StatusAdapter;
use App\Service\SnapshotProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SnapshotProviderTest extends TestCase
{
    public function testAdaptersFillBlocksIndependently(): void
    {
        $requestedUrls = [];

        $client = new MockHttpClient(static function (string $method, string $url) use (&$requestedUrls) {
            $requestedUrls[] = $url;

            return match ($url) {
                'http://api.test/status/api' => new MockResponse(
                    (string) file_get_contents(__DIR__.'/../Fixtures/sources/status_api_qwen4.json'),
                    ['http_code' => 200],
                ),
                'http://api.test/bench/api' => throw new TransportException('Operation timed out'),
                'http://api.test/v1/health' => new MockResponse('{broken', ['http_code' => 200]),
                'http://api.test/v1/status' => new MockResponse(
                    (string) file_get_contents(__DIR__.'/../Fixtures/sources/v1_status_qwen4.json'),
                    ['http_code' => 200],
                ),
                default => throw new \LogicException('Unexpected URL '.$url),
            };
        });

        $provider = new SnapshotProvider(
            new StatusApiAdapter($client, 'http://api.test'),
            new BenchApiAdapter($client, 'http://api.test'),
            new V1HealthAdapter($client, 'http://api.test'),
            new V1StatusAdapter($client, 'http://api.test', 'test-token'),
        );

        $snapshot = $provider->current();
        $encoded = json_decode(json_encode($snapshot, \JSON_THROW_ON_ERROR), true, 512, \JSON_THROW_ON_ERROR);

        self::assertSame('degraded', $encoded['status']);
        self::assertSame('ok', $encoded['blocks']['engine']['status']);
        self::assertSame('qwen4-fast-sm75', $encoded['blocks']['engine']['data']['model']);
        self::assertSame('unknown', $encoded['blocks']['benchmarks']['status']);
        self::assertSame('timeout', $encoded['blocks']['benchmarks']['errors'][0]['code']);
        self::assertSame('unknown', $encoded['blocks']['health']['status']);
        self::assertSame('invalid_json', $encoded['blocks']['health']['errors'][0]['code']);
        self::assertSame('ok', $encoded['blocks']['status']['status']);
        self::assertSame('qwen4_ud_iq4xs.q4iq', $encoded['blocks']['status']['data']['models']['chat']['name']);
        self::assertTrue($encoded['blocks']['status']['data']['models']['chat']['resident']);
        self::assertSame('unknown', $encoded['blocks']['stats']['status']);
        self::assertNull($encoded['blocks']['stats']['data']);
        self::assertSame('unknown', $encoded['blocks']['hardware']['status']);
        self::assertNull($encoded['blocks']['hardware']['data']);
        self::assertSame(
            [
                'http://api.test/status/api',
                'http://api.test/bench/api',
                'http://api.test/v1/health',
                'http://api.test/v1/status',
            ],
            $requestedUrls,
        );
    }

    public function testAllSourceFailuresLeaveOverallUnknown(): void
    {
        $client = new MockHttpClient(static function (): MockResponse {
            throw new TransportException('Connection refused');
        });

        $provider = new SnapshotProvider(
            new StatusApiAdapter($client, 'http://api.test'),
            new BenchApiAdapter($client, 'http://api.test'),
            new V1HealthAdapter($client, 'http://api.test'),
            new V1StatusAdapter($client, 'http://api.test', 'test-token'),
        );

        $snapshot = $provider->current();

        self::assertSame('unknown', $snapshot->status()->value);
        foreach (['engine', 'benchmarks', 'health', 'status'] as $name) {
            self::assertSame('unknown', $snapshot->blocks[$name]->status->value);
            self::assertNull($snapshot->blocks[$name]->data);
            self::assertSame('unavailable', $snapshot->blocks[$name]->errors[0]->code);
        }
        self::assertSame('unknown', $snapshot->blocks['stats']->status->value);
        self::assertSame('unknown', $snapshot->blocks['hardware']->status->value);
    }
}
