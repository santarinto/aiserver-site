<?php

namespace App\Tests\ClickHouse;

use App\ClickHouse\ClickHouseClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ClickHouseClientTest extends TestCase
{
    public function testSelectSendsReadOnlyQueryAndParsesRows(): void
    {
        $captured = [];
        $fixture = (string) file_get_contents(__DIR__.'/../Fixtures/clickhouse/rows.json');

        $client = new MockHttpClient(
            static function (string $method, string $url, array $options) use (&$captured, $fixture): MockResponse {
                $captured = [
                    'method' => $method,
                    'url' => $url,
                    'options' => $options,
                ];

                return new MockResponse($fixture, ['http_code' => 200]);
            },
        );

        $result = (new ClickHouseClient($client, 'http://clickhouse.test:8123', 'panel-user', 'panel-pass'))->select(
            'SELECT model, count() AS requests FROM stats.requests GROUP BY model',
        );

        self::assertTrue($result->ok);
        self::assertSame([
            ['model' => 'qwen4-fast-sm75', 'requests' => '1'],
            ['model' => 'glm-5.3-flash', 'requests' => '2'],
        ], $result->rows);
        self::assertSame('POST', $captured['method']);
        self::assertSame('http://clickhouse.test:8123/', $captured['url']);
        self::assertGreaterThanOrEqual(1.0, $captured['options']['timeout']);
        self::assertLessThanOrEqual(3.0, $captured['options']['timeout']);
        self::assertContains('X-ClickHouse-User: panel-user', $captured['options']['headers']);
        self::assertContains('X-ClickHouse-Key: panel-pass', $captured['options']['headers']);
        self::assertStringStartsWith('SELECT model, count() AS requests', $captured['options']['body']);
        self::assertStringEndsWith("\nFORMAT JSON", $captured['options']['body']);
    }

    public function testRejectsNonSelectQueryWithoutNetworkRequest(): void
    {
        $httpClient = new MockHttpClient();
        $result = (new ClickHouseClient($httpClient, 'http://clickhouse.test:8123'))->select(
            'INSERT INTO stats.requests VALUES (1)',
        );

        self::assertFalse($result->ok);
        self::assertSame('read_only', $result->errorCode);
        self::assertSame([], $result->rows);
        self::assertSame(0, $httpClient->getRequestsCount());
    }

    public function testNotConfiguredWhenUrlIsEmpty(): void
    {
        $httpClient = new MockHttpClient();
        $result = (new ClickHouseClient($httpClient, ''))->select('SELECT 1');

        self::assertFalse($result->ok);
        self::assertSame('not_configured', $result->errorCode);
        self::assertSame(0, $httpClient->getRequestsCount());
    }

    #[DataProvider('failureCases')]
    public function testFailuresBecomeResultsWithoutExceptions(string $failure, string $expectedCode, string $expectedMessage): void
    {
        $httpClient = new MockHttpClient(static function () use ($failure): MockResponse {
            return match ($failure) {
                'timeout' => throw new TransportException('cURL error 28: Operation timed out after 2000 milliseconds'),
                'unavailable' => throw new TransportException('Failed to connect: Connection refused'),
                'invalid_json' => new MockResponse('{broken', ['http_code' => 200]),
                'missing_data' => new MockResponse('{"meta":[]}', ['http_code' => 200]),
                'non_object_row' => new MockResponse('{"data":[[1,2]]}', ['http_code' => 200]),
                'http_500' => new MockResponse('Internal error', ['http_code' => 500]),
                'unexpected' => throw new RuntimeException('boom'),
            };
        });

        $result = (new ClickHouseClient($httpClient, 'http://clickhouse.test:8123', 'u', 'secret'))->select('SELECT 1');

        self::assertFalse($result->ok);
        self::assertSame($expectedCode, $result->errorCode);
        self::assertSame($expectedMessage, $result->errorMessage);
        self::assertSame([], $result->rows);
        self::assertStringNotContainsString('secret', (string) $result->errorMessage);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function failureCases(): iterable
    {
        yield 'timeout' => ['timeout', 'timeout', 'ClickHouse request timed out'];
        yield 'unavailable' => ['unavailable', 'unavailable', 'ClickHouse is unavailable'];
        yield 'invalid json' => ['invalid_json', 'invalid_json', 'ClickHouse returned invalid JSON'];
        yield 'missing data' => ['missing_data', 'invalid_json', 'ClickHouse returned invalid JSON'];
        yield 'non object row' => ['non_object_row', 'invalid_json', 'ClickHouse returned invalid JSON'];
        yield 'http error' => ['http_500', 'http_500', 'ClickHouse returned HTTP 500'];
        yield 'unexpected' => ['unexpected', 'unexpected', 'Unexpected ClickHouse error'];
    }
}
