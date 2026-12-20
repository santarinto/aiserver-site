<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class InferenceSpeedControllerTest extends WebTestCase
{
    public function testSpeedPageRendersOnRoot(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'text/html; charset=UTF-8');
        self::assertSelectorExists('h1.visually-hidden');
        self::assertSelectorTextContains('h1', 'Скорость инференса');
        self::assertSelectorExists('link[rel="stylesheet"][href="/styles/app.css?v=3"]');
        self::assertSelectorExists('header.site-header dl.hardware-header');
        self::assertSelectorExists('header.site-header .server-status');
        self::assertSelectorExists('main.content-panel section.speed-section');
        self::assertSelectorNotExists('.page__header');
        self::assertSelectorExists('section.speed-section[aria-labelledby="speed-agent-title"]');
        self::assertSelectorExists('section.speed-section[aria-labelledby="speed-chat-title"]');
        self::assertSelectorTextSame('#speed-agent-title', 'Агентская разработка');
        self::assertSelectorTextSame('#speed-chat-title', 'Чат');
        self::assertSelectorExists('.server-status--unknown');
        self::assertSelectorTextContains('.server-status__label', 'Статус неизвестен');
        self::assertSelectorExists('dl.hardware-header');
        self::assertSelectorTextContains('dl.hardware-header dt', 'GPU');
        self::assertSelectorTextContains('dl.hardware-header', 'VRAM');
        self::assertSelectorTextContains('dl.hardware-header', 'В VRAM сейчас');
        self::assertSelectorExists('#disk-models-title');
        self::assertSelectorTextContains('#disk-models-title', 'Модели на диске (10 ТБ)');
        self::assertSelectorNotExists('nav.filters');
        self::assertStringContainsString('Нет данных: источник временно недоступен.', (string) $client->getResponse()->getContent());
    }

    public function testSpeedPageShowsAgentAndChatEvenWithLegacyFilterQuery(): void
    {
        $client = static::createClient();
        $client->request('GET', '/?filter=chat');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('#speed-agent-title', 'Агентская разработка');
        self::assertSelectorTextSame('#speed-chat-title', 'Чат');
        self::assertSelectorTextContains('h1', 'Скорость инференса');
    }

    public function testApiReturnsErrorReportWhenClickHouseIsNotConfigured(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/inference/speed?filter=chat');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/json');

        $payload = json_decode(
            (string) $client->getResponse()->getContent(),
            true,
            512,
            \JSON_THROW_ON_ERROR,
        );

        self::assertSame(['status', 'generated_at', 'filter', 'periods', 'models', 'errors'], array_keys($payload));
        self::assertSame('error', $payload['status']);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $payload['generated_at']);
        self::assertSame('chat', $payload['filter']);
        self::assertSame(['1h', '24h', '30d', 'all'], $payload['periods']);
        self::assertSame([], $payload['models']);
        self::assertSame('clickhouse', $payload['errors'][0]['source']);
        self::assertSame('not_configured', $payload['errors'][0]['code']);
    }

    public function testApiDefaultsToAllFilter(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/inference/speed');

        self::assertResponseIsSuccessful();
        $payload = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('all', $payload['filter']);
    }

    public function testApiRejectsUnknownFilter(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/inference/speed?filter=unknown');

        self::assertResponseStatusCodeSame(400);
        $payload = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('error', $payload['status']);
        self::assertSame('unknown', $payload['filter']);
        self::assertSame('invalid_filter', $payload['errors'][0]['code']);
    }

    public function testApiIsReadOnly(): void
    {
        $client = static::createClient();
        $client->request('POST', '/api/inference/speed');

        self::assertResponseStatusCodeSame(405);
    }
}
