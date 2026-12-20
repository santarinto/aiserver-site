<?php

namespace App\Adapter;

use App\Dto\SnapshotBlock;
use App\Dto\SnapshotError;
use App\Dto\SnapshotStatus;
use DateTimeImmutable;
use DateTimeZone;
use JsonException;
use stdClass;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Throwable;

abstract class AbstractJsonSourceAdapter
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $source,
        private readonly string $url,
        private readonly float $timeout,
        private readonly ?string $bearerToken = null,
    ) {
    }

    public function fetch(): SnapshotBlock
    {
        try {
            $options = [
                'headers' => ['Accept' => 'application/json'],
                'timeout' => $this->timeout,
            ];

            if (null !== $this->bearerToken && '' !== $this->bearerToken) {
                $options['headers']['Authorization'] = 'Bearer '.$this->bearerToken;
            }

            $response = $this->httpClient->request('GET', $this->url, $options);
            $statusCode = $response->getStatusCode();

            if (200 !== $statusCode) {
                return $this->failure('http_'.$statusCode, sprintf('Source returned HTTP %d', $statusCode));
            }

            $content = $response->getContent(false);
            $decoded = json_decode($content, false, 512, JSON_THROW_ON_ERROR);

            if (!$decoded instanceof stdClass) {
                throw new JsonException('Source response must be a JSON object.');
            }

            $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($data)) {
                throw new JsonException('Source response must be a JSON object.');
            }

            return new SnapshotBlock(
                SnapshotStatus::Ok,
                new DateTimeImmutable('now', new DateTimeZone('UTC')),
                $data,
            );
        } catch (JsonException) {
            return $this->failure('invalid_json', 'Source returned invalid JSON');
        } catch (TransportExceptionInterface $exception) {
            if ($this->isTimeout($exception)) {
                return $this->failure('timeout', 'Source request timed out');
            }

            return $this->failure('unavailable', 'Source is unavailable');
        } catch (Throwable) {
            return $this->failure('unexpected', 'Unexpected source error');
        }
    }

    private function failure(string $code, string $message): SnapshotBlock
    {
        return new SnapshotBlock(
            SnapshotStatus::Unknown,
            null,
            null,
            [new SnapshotError($this->source, $message, $code)],
        );
    }

    private function isTimeout(TransportExceptionInterface $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'timed out')
            || str_contains($message, 'timeout')
            || str_contains($message, 'deadline');
    }
}
