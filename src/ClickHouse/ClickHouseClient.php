<?php

namespace App\ClickHouse;

use JsonException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Throwable;

final class ClickHouseClient
{
    public const float TIMEOUT_SECONDS = 2.0;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[Autowire('%env(CLICKHOUSE_URL)%')]
        private readonly string $url = '',
        #[Autowire('%env(CLICKHOUSE_USER)%')]
        private readonly string $user = '',
        #[Autowire('%env(CLICKHOUSE_PASSWORD)%')]
        private readonly string $password = '',
        private readonly float $timeout = self::TIMEOUT_SECONDS,
    ) {
    }

    public function select(string $sql): ClickHouseResult
    {
        if ('' === trim($this->url)) {
            return ClickHouseResult::failure('not_configured', 'ClickHouse connection is not configured');
        }

        if (!preg_match('/^\s*(SELECT|WITH)\b/i', $sql)) {
            return ClickHouseResult::failure('read_only', 'Only SELECT queries are allowed');
        }

        try {
            $options = [
                'headers' => [
                    'Accept' => 'application/json',
                    'Content-Type' => 'text/plain; charset=utf-8',
                ],
                'body' => rtrim($sql, " \t\n\r\0\x0B;")."\nFORMAT JSON",
                'timeout' => $this->timeout,
            ];

            if ('' !== $this->user) {
                $options['headers']['X-ClickHouse-User'] = $this->user;
            }

            if ('' !== $this->password) {
                $options['headers']['X-ClickHouse-Key'] = $this->password;
            }

            $response = $this->httpClient->request('POST', $this->url, $options);
            $statusCode = $response->getStatusCode();

            if (200 !== $statusCode) {
                return ClickHouseResult::failure('http_'.$statusCode, sprintf('ClickHouse returned HTTP %d', $statusCode));
            }

            $content = $response->getContent(false);
            $decoded = json_decode($content, false, 512, JSON_THROW_ON_ERROR);

            if (!$decoded instanceof \stdClass || !isset($decoded->data) || !is_array($decoded->data)) {
                throw new JsonException('ClickHouse response must contain a data array.');
            }

            $rows = [];
            foreach ($decoded->data as $row) {
                if (!$row instanceof \stdClass) {
                    throw new JsonException('ClickHouse row must be an object.');
                }
                $rows[] = (array) $row;
            }

            return ClickHouseResult::ok($rows);
        } catch (JsonException) {
            return ClickHouseResult::failure('invalid_json', 'ClickHouse returned invalid JSON');
        } catch (TransportExceptionInterface $exception) {
            if ($this->isTimeout($exception)) {
                return ClickHouseResult::failure('timeout', 'ClickHouse request timed out');
            }

            return ClickHouseResult::failure('unavailable', 'ClickHouse is unavailable');
        } catch (Throwable) {
            return ClickHouseResult::failure('unexpected', 'Unexpected ClickHouse error');
        }
    }

    private function isTimeout(TransportExceptionInterface $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'timed out')
            || str_contains($message, 'timeout')
            || str_contains($message, 'deadline');
    }
}
