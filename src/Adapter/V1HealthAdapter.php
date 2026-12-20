<?php

namespace App\Adapter;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class V1HealthAdapter extends AbstractJsonSourceAdapter
{
    public const float TIMEOUT_SECONDS = 2.0;

    public function __construct(
        HttpClientInterface $httpClient,
        #[Autowire('%env(AI_API_BASE_URL)%')]
        string $baseUrl = 'http://localhost:8100',
    ) {
        parent::__construct(
            httpClient: $httpClient,
            source: 'v1_health',
            url: rtrim($baseUrl, '/').'/v1/health',
            timeout: self::TIMEOUT_SECONDS,
        );
    }
}
