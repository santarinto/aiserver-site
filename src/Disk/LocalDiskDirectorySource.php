<?php

namespace App\Disk;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Throwable;

final class LocalDiskDirectorySource implements DiskDirectorySourceInterface
{
    public function __construct(
        #[Autowire('%env(DISK_MODELS_DIR)%')]
        private readonly string $root = '',
    ) {
    }

    public function fetchDirectories(): array
    {
        $root = rtrim(trim($this->root), '/');
        if ('' === $root || !is_dir($root)) {
            return [];
        }

        $sizes = $this->sizes($root);
        if ([] === $sizes) {
            return [];
        }

        $directories = [];
        foreach ($sizes as $name => $sizeBytes) {
            $path = $root.'/'.$name;
            if (!is_dir($path)) {
                continue;
            }
            $directories[$name] = new DiskDirectory(
                $name,
                $sizeBytes,
                $this->hasVisionFiles($path),
            );
        }

        return $directories;
    }

    /**
     * @return array<string, int>
     */
    private function sizes(string $root): array
    {
        $pipes = [];
        $process = @proc_open(
            ['du', '-B1', '-d', '1', $root],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            null,
            ['bypass_shell' => true],
        );
        if (!is_resource($process)) {
            return [];
        }

        @fclose($pipes[0]);
        $output = (string) @stream_get_contents($pipes[1]);
        @stream_get_contents($pipes[2]);
        @fclose($pipes[1]);
        @fclose($pipes[2]);
        if (0 !== proc_close($process)) {
            return [];
        }

        $sizes = [];
        $rootPrefix = $root.'/';
        foreach (preg_split('/\R/', $output) ?: [] as $line) {
            $parts = explode("\t", $line, 2);
            if (2 !== count($parts) || !ctype_digit(trim($parts[0]))) {
                continue;
            }
            $path = rtrim(trim($parts[1]), '/');
            if ($path === $root || !str_starts_with($path, $rootPrefix)) {
                continue;
            }
            $name = substr($path, strlen($rootPrefix));
            if ('' === $name || str_contains($name, '/')) {
                continue;
            }
            $sizes[$name] = (int) trim($parts[0]);
        }

        return $sizes;
    }

    private function hasVisionFiles(string $path): bool
    {
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST,
            );
            $iterator->setMaxDepth(2);
            foreach ($iterator as $file) {
                $name = strtolower($file->getFilename());
                if (str_contains($name, 'mmproj') || str_contains($name, 'vision')) {
                    return true;
                }
            }
        } catch (Throwable) {
            return false;
        }

        return false;
    }
}
