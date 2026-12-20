<?php

namespace App\Adapter;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class BenchApiAdapter extends AbstractJsonSourceAdapter
{
    public const float TIMEOUT_SECONDS = 3.0;

    public function __construct(
        HttpClientInterface $httpClient,
        #[Autowire('%env(AI_API_BASE_URL)%')]
        string $baseUrl = 'http://127.0.0.1:8100',
    ) {
        parent::__construct(
            httpClient: $httpClient,
            source: 'bench_api',
            url: rtrim($baseUrl, '/').'/bench/api',
            timeout: self::TIMEOUT_SECONDS,
        );
    }
}
