<?php

namespace App\Tests\Adapter;

use App\Adapter\AbstractJsonSourceAdapter;
use App\Adapter\BenchApiAdapter;
use App\Adapter\StatusApiAdapter;
use App\Adapter\V1HealthAdapter;
use App\Adapter\V1StatusAdapter;
use App\Dto\SnapshotStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class SourceAdaptersTest extends TestCase
{
    #[DataProvider('successCases')]
    public function testFetchesJsonFixture(
        string $adapterClass,
        string $path,
        string $fixture,
        float $expectedTimeout,
        ?string $token,
    ): void {
        $raw = (string) file_get_contents(__DIR__.'/../Fixtures/sources/'.$fixture);
        $expected = json_decode($raw, true, 512, \JSON_THROW_ON_ERROR);
        $captured = [];

        $client = new MockHttpClient(
            static function (string $method, string $url, array $options) use (&$captured, $raw): MockResponse {
                $captured = [
                    'method' => $method,
                    'url' => $url,
                    'options' => $options,
                ];

                return new MockResponse(
                    $raw,
                    ['http_code' => 200, 'response_headers' => ['content-type' => 'application/json']],
                );
            },
        );

        $block = $this->createAdapter($adapterClass, $client, $token)->fetch();

        self::assertSame('GET', $captured['method']);
        self::assertSame('http://api.test'.$path, $captured['url']);
        self::assertGreaterThanOrEqual(1.0, $captured['options']['timeout']);
        self::assertLessThanOrEqual(3.0, $captured['options']['timeout']);
        self::assertSame($expectedTimeout, $captured['options']['timeout']);

        self::assertContains('Accept: application/json', $captured['options']['headers']);
        if (null !== $token) {
            self::assertContains('Authorization: Bearer '.$token, $captured['options']['headers']);
        } else {
            foreach ($captured['options']['headers'] as $header) {
                self::assertStringNotContainsString('Authorization', $header);
            }
        }

        self::assertSame(SnapshotStatus::Ok, $block->status);
        self::assertNotNull($block->fetchedAt);
        self::assertSame([], $block->errors);
        self::assertSame($expected, $block->data);

        if (null !== $token) {
            self::assertStringNotContainsString($token, json_encode($block, \JSON_THROW_ON_ERROR));
        }
    }

    /**
     * @return iterable<string, array{string, string, string, float, ?string}>
     */
    public static function successCases(): iterable
    {
        yield 'status api qwen4' => [StatusApiAdapter::class, '/status/api', 'status_api_qwen4.json', 1.5, null];
        yield 'bench api' => [BenchApiAdapter::class, '/bench/api', 'bench_api.json', 3.0, null];
        yield 'v1 health' => [V1HealthAdapter::class, '/v1/health', 'v1_health.json', 2.0, null];
        yield 'v1 health degraded' => [V1HealthAdapter::class, '/v1/health', 'v1_health_degraded.json', 2.0, null];
        yield 'v1 status qwen4' => [V1StatusAdapter::class, '/v1/status', 'v1_status_qwen4.json', 2.0, 'test-token'];
    }

    public function testQwen4FixtureKeepsNullQuantAndCards(): void
    {
        $client = new MockHttpClient(new MockResponse(
            (string) file_get_contents(__DIR__.'/../Fixtures/sources/status_api_qwen4.json'),
            ['http_code' => 200],
        ));

        $block = (new StatusApiAdapter($client, 'http://api.test'))->fetch();

        self::assertSame('qwen4-fast-sm75', $block->data['model']);
        self::assertArrayHasKey('quant', $block->data);
        self::assertNull($block->data['quant']);
        self::assertTrue($block->data['engine_ok']);
        self::assertCount(2, $block->data['vram']);
    }

    public function testDegradedHealthFixtureIsPassedThrough(): void
    {
        $client = new MockHttpClient(new MockResponse(
            (string) file_get_contents(__DIR__.'/../Fixtures/sources/v1_health_degraded.json'),
            ['http_code' => 200],
        ));

        $block = (new V1HealthAdapter($client, 'http://api.test'))->fetch();

        self::assertSame(SnapshotStatus::Ok, $block->status);
        self::assertSame('degraded', $block->data['status']);
        self::assertSame('failed', $block->data['backends']['chat']['state']);
        self::assertSame('down', $block->data['storage']['clickhouse']['state']);
        self::assertSame(3, $block->data['queue_depth']);
    }

    #[DataProvider('failureCases')]
    public function testFailuresBecomeUnknownBlocks(
        string $adapterClass,
        string $source,
        string $failure,
        string $expectedCode,
        string $expectedMessage,
    ): void {
        $client = new MockHttpClient(static function () use ($failure): MockResponse {
            return match ($failure) {
                'timeout' => throw new TransportException('cURL error 28: Operation timed out after 2000 milliseconds'),
                'unavailable' => throw new TransportException('Failed to connect: Connection refused'),
                'unexpected' => throw new \RuntimeException('boom'),
                'broken_json' => new MockResponse('{"broken":', ['http_code' => 200]),
                'non_object_json' => new MockResponse('[1, 2]', ['http_code' => 200]),
                'http_401' => new MockResponse('{"detail":"unauthorized"}', ['http_code' => 401]),
            };
        });

        $block = $this->createAdapter($adapterClass, $client)->fetch();

        self::assertSame(SnapshotStatus::Unknown, $block->status);
        self::assertNull($block->fetchedAt);
        self::assertNull($block->data);
        self::assertCount(1, $block->errors);
        self::assertSame($source, $block->errors[0]->source);
        self::assertSame($expectedCode, $block->errors[0]->code);
        self::assertSame($expectedMessage, $block->errors[0]->message);
    }

    /**
     * @return iterable<string, array{string, string, string, string, string}>
     */
    public static function failureCases(): iterable
    {
        $adapters = [
            'status api' => [StatusApiAdapter::class, 'status_api'],
            'bench api' => [BenchApiAdapter::class, 'bench_api'],
            'v1 health' => [V1HealthAdapter::class, 'v1_health'],
            'v1 status' => [V1StatusAdapter::class, 'v1_status'],
        ];

        $failures = [
            'timeout' => ['timeout', 'timeout', 'Source request timed out'],
            'unavailable' => ['unavailable', 'unavailable', 'Source is unavailable'],
            'invalid json' => ['broken_json', 'invalid_json', 'Source returned invalid JSON'],
            'non object json' => ['non_object_json', 'invalid_json', 'Source returned invalid JSON'],
            'http error' => ['http_401', 'http_401', 'Source returned HTTP 401'],
            'unexpected' => ['unexpected', 'unexpected', 'Unexpected source error'],
        ];

        foreach ($adapters as $adapterName => [$adapterClass, $source]) {
            foreach ($failures as $failureName => [$kind, $code, $message]) {
                yield $adapterName.' '.$failureName => [
                    $adapterClass,
                    $source,
                    $kind,
                    $code,
                    $message,
                ];
            }
        }
    }

    private function createAdapter(string $adapterClass, HttpClientInterface $client, ?string $token = null): AbstractJsonSourceAdapter
    {
        return match ($adapterClass) {
            StatusApiAdapter::class => new StatusApiAdapter($client, 'http://api.test'),
            BenchApiAdapter::class => new BenchApiAdapter($client, 'http://api.test'),
            V1HealthAdapter::class => new V1HealthAdapter($client, 'http://api.test'),
            V1StatusAdapter::class => new V1StatusAdapter($client, 'http://api.test', $token ?? ''),
            default => throw new \InvalidArgumentException('Unknown adapter '.$adapterClass),
        };
    }


}
