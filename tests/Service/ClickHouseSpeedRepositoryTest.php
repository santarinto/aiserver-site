<?php

namespace App\Tests\Service;

use App\ClickHouse\ClickHouseClient;
use App\Service\ClickHouseSpeedRepository;
use DateTimeZone;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use PHPUnit\Framework\TestCase;

final class ClickHouseSpeedRepositoryTest extends TestCase
{
    public function testFetchesAndNormalizesSamplesWithMetricColumnsOnly(): void
    {
        $captured = [];
        $fixture = (string) file_get_contents(__DIR__.'/../Fixtures/clickhouse/samples.json');
        $httpClient = new MockHttpClient(
            static function (string $method, string $url, array $options) use (&$captured, $fixture): MockResponse {
                $captured = $options;
                return new MockResponse($fixture, ['http_code' => 200]);
            },
        );

        $repository = new ClickHouseSpeedRepository(
            new ClickHouseClient($httpClient, 'http://clickhouse.test:8123', 'user', 'pass'),
        );

        $result = $repository->fetchSamples();

        self::assertTrue($result->ok);
        self::assertCount(2, $result->samples);
        self::assertSame('stats_requests', $result->samples[0]->source);
        self::assertSame('model-a', $result->samples[0]->model);
        self::assertSame('agent-cli', $result->samples[0]->client);
        self::assertSame('llama.cpp', $result->samples[0]->engine);
        self::assertSame('UD-Q4_K_M', $result->samples[0]->modelQuant);
        self::assertSame(100.0, $result->samples[0]->tokens);
        self::assertSame(2.5, $result->samples[0]->decodeSeconds);
        self::assertSame('UTC', $result->samples[0]->timestamp->getTimezone()->getName());
        self::assertSame(1766100000, $result->samples[0]->timestamp->getTimestamp());

        self::assertSame('chat_history', $result->samples[1]->source);
        self::assertSame('model-b', $result->samples[1]->model);
        self::assertSame('web-chat', $result->samples[1]->client);
        self::assertNull($result->samples[1]->engine);
        self::assertNull($result->samples[1]->modelQuant);

        $sql = $captured['body'];
        self::assertStringContainsString('stats.requests', $sql);
        self::assertStringContainsString('localmind.chat_history', $sql);
        self::assertStringContainsString('decode_tps', $sql);
        self::assertStringContainsString('predicted_n', $sql);
        self::assertStringContainsString('engine AS engine', $sql);
        self::assertStringContainsString("ifNull(model_quant, '') AS model_quant", $sql);
        self::assertStringNotContainsString('engine_version', $sql);
        foreach (['request_raw', 'response_raw', 'response_text', 'user_text', 'assistant_text', 'reasoning', 'INSERT', 'UPDATE', 'DELETE'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $sql, $forbidden);
        }
    }

    public function testPassesClickHouseFailureThroughWithoutException(): void
    {
        $httpClient = new MockHttpClient(static function (): MockResponse {
            throw new TransportException('Connection refused');
        });
        $repository = new ClickHouseSpeedRepository(
            new ClickHouseClient($httpClient, 'http://clickhouse.test:8123'),
        );

        $result = $repository->fetchSamples();

        self::assertFalse($result->ok);
        self::assertSame('unavailable', $result->errorCode);
        self::assertSame([], $result->samples);
    }

    public function testInvalidRowBecomesFailureWithoutException(): void
    {
        $httpClient = new MockHttpClient(new MockResponse(
            '{"data":[{"source":"unknown","ts":"1","model":"m","tokens":"10","decode_seconds":"1"}]}',
            ['http_code' => 200],
        ));
        $repository = new ClickHouseSpeedRepository(
            new ClickHouseClient($httpClient, 'http://clickhouse.test:8123'),
        );

        $result = $repository->fetchSamples();

        self::assertFalse($result->ok);
        self::assertSame('invalid_response', $result->errorCode);
    }
}
