<?php

namespace App\Adapter;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class V1StatusAdapter extends AbstractJsonSourceAdapter
{
    public const float TIMEOUT_SECONDS = 2.0;

    public function __construct(
        HttpClientInterface $httpClient,
        #[Autowire('%env(AI_API_BASE_URL)%')]
        string $baseUrl = 'http://localhost:8100',
        #[Autowire('%env(AI_API_TOKEN)%')]
        string $token = '',
    ) {
        parent::__construct(
            httpClient: $httpClient,
            source: 'v1_status',
            url: rtrim($baseUrl, '/').'/v1/status',
            timeout: self::TIMEOUT_SECONDS,
            bearerToken: '' === $token ? null : $token,
        );
    }
}
