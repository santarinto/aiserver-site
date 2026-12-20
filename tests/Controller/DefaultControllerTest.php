<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class DefaultControllerTest extends WebTestCase
{
    public function testWelcomePage(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'text/html; charset=UTF-8');
        self::assertSelectorTextContains('h1', 'Панель владельца');
        self::assertSelectorExists('link[rel="stylesheet"][href="/styles/app.css"]');
    }

    public function testHealthz(): void
    {
        $client = static::createClient();
        $client->request('GET', '/healthz');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        self::assertSame(
            ['status' => 'ok'],
            json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR),
        );
    }
}
