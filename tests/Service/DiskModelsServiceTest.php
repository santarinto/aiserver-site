<?php

namespace App\Tests\Service;

use App\Classification\EngineLabelResolver;
use App\Disk\DiskDirectory;
use App\Disk\DiskDirectorySourceInterface;
use App\Disk\DiskModelRegistryEntry;
use App\Disk\DiskModelRegistrySourceInterface;
use App\Service\DiskModelsService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class DiskModelsServiceTest extends TestCase
{
    public function testBuildsRowsFromFilesystemRegistryAndLocalMapping(): void
    {
        $mapping = $this->writeMapping([
            'custom-dir' => [
                'name' => 'Custom Model',
                'params_b' => 35,
                'engine' => 'llama.cpp',
                'vision' => true,
            ],
            'hidden-dir' => ['hidden' => true],
            'Model-9B' => [],
        ]);
        $service = $this->service(
            [
                new DiskDirectory('Maya-M', 50_000_000_000, true),
                new DiskDirectory('custom-dir', 10_000_000_000, false),
                new DiskDirectory('Model-9B', 5_000_000_000, false),
                new DiskDirectory('hidden-dir', 1_000_000_000, true),
                new DiskDirectory('unlisted-dir', 1_000_000_000, true),
            ],
            [
                new DiskModelRegistryEntry('GLM-5.3-Flash Maya-M', 321.0, 'maya', ['maya-m']),
            ],
            $mapping,
        );

        $rows = $service->current();

        self::assertCount(3, $rows);
        self::assertSame('GLM-5.3-Flash Maya-M', $rows[0]->name);
        self::assertSame('321B', $rows[0]->formattedParameters());
        self::assertSame('project-maya', $rows[0]->engine);
        self::assertSame('50.0 ГБ', $rows[0]->formattedSizeGb());
        self::assertSame('да', $rows[0]->visionLabel());

        self::assertSame('Custom Model', $rows[1]->name);
        self::assertSame('35B', $rows[1]->formattedParameters());
        self::assertSame('llama.cpp', $rows[1]->engine);
        self::assertSame('да', $rows[1]->visionLabel());

        self::assertSame('Model-9B', $rows[2]->name);
        self::assertSame('9B', $rows[2]->formattedParameters());
        self::assertNull($rows[2]->engine);
    }

    public function testUnknownMappingAndSourcesReturnEmptyList(): void
    {
        $service = new DiskModelsService(
            new FakeDiskDirectorySource([]),
            new FakeDiskModelRegistrySource([]),
            new EngineLabelResolver('/nonexistent/engine_labels.local.php'),
            new ArrayAdapter(),
            '/nonexistent/disk_models.local.php',
        );

        self::assertSame([], $service->current());
    }

    public function testCachesRows(): void
    {
        $directories = new CountingDiskDirectorySource([
            new DiskDirectory('Maya-M', 50_000_000_000, true),
        ]);
        $service = new DiskModelsService(
            $directories,
            new FakeDiskModelRegistrySource([
                new DiskModelRegistryEntry('GLM-5.3-Flash Maya-M', 321.0, 'maya', ['maya-m']),
            ]),
            new EngineLabelResolver('/nonexistent/engine_labels.local.php'),
            new ArrayAdapter(),
            '/nonexistent/disk_models.local.php',
        );

        $first = $service->current();
        $second = $service->current();

        self::assertSame(1, $directories->calls);
        self::assertEquals($first, $second);
    }

    /**
     * @param list<DiskDirectory> $directories
     * @param list<DiskModelRegistryEntry> $entries
     */
    private function service(array $directories, array $entries, string $mapping): DiskModelsService
    {
        return new DiskModelsService(
            new FakeDiskDirectorySource($directories),
            new FakeDiskModelRegistrySource($entries),
            new EngineLabelResolver('/nonexistent/engine_labels.local.php'),
            new ArrayAdapter(),
            $mapping,
        );
    }

    /**
     * @param array<string, mixed> $mapping
     */
    private function writeMapping(array $mapping): string
    {
        $path = tempnam(sys_get_temp_dir(), 'disk_models_');
        if (false === $path) {
            throw new \RuntimeException('Cannot create temporary mapping file.');
        }
        file_put_contents($path, '<?php return '.var_export($mapping, true).';');

        return $path;
    }
}

final class FakeDiskDirectorySource implements DiskDirectorySourceInterface
{
    /**
     * @param list<DiskDirectory> $directories
     */
    public function __construct(
        private readonly array $directories,
    ) {
    }

    public function fetchDirectories(): array
    {
        $result = [];
        foreach ($this->directories as $directory) {
            $result[$directory->name] = $directory;
        }

        return $result;
    }
}

final class CountingDiskDirectorySource implements DiskDirectorySourceInterface
{
    public int $calls = 0;

    /**
     * @param list<DiskDirectory> $directories
     */
    public function __construct(
        private readonly array $directories,
    ) {
    }

    public function fetchDirectories(): array
    {
        ++$this->calls;
        $result = [];
        foreach ($this->directories as $directory) {
            $result[$directory->name] = $directory;
        }

        return $result;
    }
}

final class FakeDiskModelRegistrySource implements DiskModelRegistrySourceInterface
{
    /**
     * @param list<DiskModelRegistryEntry> $entries
     */
    public function __construct(
        private readonly array $entries,
    ) {
    }

    public function fetchEntries(): array
    {
        return $this->entries;
    }
}
