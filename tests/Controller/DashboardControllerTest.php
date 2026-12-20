<?php

namespace App\Tests\Controller;

use App\Dto\DashboardSnapshot;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class DashboardControllerTest extends WebTestCase
{
    public function testSnapshotEndpointReturnsContractShape(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/dashboard/snapshot');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/json');

        $payload = json_decode(
            (string) $client->getResponse()->getContent(),
            true,
            512,
            \JSON_THROW_ON_ERROR,
        );

        self::assertSame(['schema_version', 'generated_at', 'status', 'blocks'], array_keys($payload));
        self::assertSame(DashboardSnapshot::SCHEMA_VERSION, $payload['schema_version']);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $payload['generated_at']);
        self::assertSame('unknown', $payload['status']);
        self::assertSame(
            ['engine', 'gpus', 'roles', 'queue', 'benchmarks', 'stats', 'hardware'],
            array_keys($payload['blocks']),
        );

        foreach ($payload['blocks'] as $block) {
            self::assertSame(['status', 'fetched_at', 'errors', 'data'], array_keys($block));
            self::assertSame('unknown', $block['status']);
            self::assertNull($block['fetched_at']);
            self::assertSame([], $block['errors']);
            self::assertNull($block['data']);
        }
    }

    public function testSnapshotEndpointIsReadOnly(): void
    {
        $client = static::createClient();
        $client->request('POST', '/api/dashboard/snapshot');

        self::assertResponseStatusCodeSame(405);
    }
}
