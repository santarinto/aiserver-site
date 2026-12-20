<?php

namespace App\Tests\Classification;

use App\Classification\EngineLabelResolver;
use PHPUnit\Framework\TestCase;

final class EngineLabelResolverTest extends TestCase
{
    public function testMapsKnownEnginesAndHandlesEmptyValues(): void
    {
        $resolver = new EngineLabelResolver('/nonexistent/engine_labels.local.php');

        self::assertSame('project-maya', $resolver->label('maya'));
        self::assertSame('llama.cpp', $resolver->label('llama.cpp'));
        self::assertSame('llama.cpp', $resolver->label('llama-server'));
        self::assertSame('qwen4-fast-sm75', $resolver->label('qwen4'));
        self::assertSame('vLLM', $resolver->label('vllm'));
        self::assertNull($resolver->label(null));
        self::assertNull($resolver->label('  '));
    }

    public function testLoadsLocalMappingAndSanitizesLabels(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'engine_labels_');
        self::assertNotFalse($path);
        file_put_contents($path, '<?php return ["custom-engine" => "Custom Engine"];');

        $resolver = new EngineLabelResolver($path);

        self::assertSame('Custom Engine', $resolver->label('custom-engine'));
        self::assertSame('unknown-engine', $resolver->label('/opt/bin/unknown-engine'));
        self::assertSame('Custom Engine', $resolver->mappingLabel('custom-engine'));
        self::assertSame('llama.cpp / qwen4-fast-sm75', $resolver->mappingLabel('llama.cpp / qwen4-fast-sm75'));
        self::assertSame('project-maya', $resolver->mappingLabel('maya'));
    }
}
