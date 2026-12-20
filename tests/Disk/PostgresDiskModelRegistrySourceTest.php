<?php

namespace App\Tests\Disk;

use App\Disk\PostgresDiskModelRegistrySource;
use PHPUnit\Framework\TestCase;

final class PostgresDiskModelRegistrySourceTest extends TestCase
{
    public function testEmptyOrUnusableDsnReturnsEmptyList(): void
    {
        self::assertSame([], (new PostgresDiskModelRegistrySource(''))->fetchEntries());
        self::assertSame(
            [],
            (new PostgresDiskModelRegistrySource('postgresql://invalid:invalid@localhost:1/missing?connect_timeout=1'))->fetchEntries(),
        );
    }

    public function testQueryUsesOnlyRegistryMetadataColumns(): void
    {
        foreach (['speedbench.models', 'name', 'total_params_b', 'engine', 'path', 'staging_path'] as $expected) {
            self::assertStringContainsString($expected, PostgresDiskModelRegistrySource::MODELS_SQL);
        }
        foreach (['notes', 'INSERT', 'UPDATE', 'DELETE'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, PostgresDiskModelRegistrySource::MODELS_SQL);
        }
    }
}
