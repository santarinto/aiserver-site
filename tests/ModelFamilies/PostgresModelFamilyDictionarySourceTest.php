<?php

namespace App\Tests\ModelFamilies;

use App\ModelFamilies\PostgresModelFamilyDictionarySource;
use PHPUnit\Framework\TestCase;

final class PostgresModelFamilyDictionarySourceTest extends TestCase
{
    public function testEmptyOrUnusableDsnReturnsEmptyDictionary(): void
    {
        self::assertSame([], (new PostgresModelFamilyDictionarySource(''))->fetchAliases());
        self::assertSame(
            [],
            (new PostgresModelFamilyDictionarySource('postgresql://invalid:invalid@localhost:1/missing?connect_timeout=1'))->fetchAliases(),
        );
    }

    public function testQueryReadsOnlyDictionaryColumns(): void
    {
        foreach (['public.model_family_aliases', 'public.model_families', 'source_id', 'base_name', 'label'] as $expected) {
            self::assertStringContainsString($expected, PostgresModelFamilyDictionarySource::ALIASES_SQL);
        }
        foreach (['INSERT', 'UPDATE', 'DELETE', 'stats.requests', 'chat_history'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, PostgresModelFamilyDictionarySource::ALIASES_SQL);
        }
    }
}
