<?php

namespace App\Hardware;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class NvidiaSmiProcessSource implements GpuProcessSourceInterface
{
    public function __construct(
        #[Autowire('%env(NVIDIA_SMI_BIN)%')]
        private readonly string $binary = 'nvidia-smi',
    ) {
    }

    public function fetchProcesses(): array
    {
        $binary = trim($this->binary);
        if ('' === $binary) {
            return [];
        }

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $pipes = [];
        $process = @proc_open(
            [$binary, '--query-compute-apps=process_name,used_memory', '--format=csv,noheader,nounits'],
            $descriptors,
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
        $exitCode = proc_close($process);
        if (0 !== $exitCode) {
            return [];
        }

        $processes = [];
        foreach (preg_split('/\R/', $output) ?: [] as $line) {
            $parts = explode(',', $line, 2);
            if (2 !== count($parts)) {
                continue;
            }
            $name = trim($parts[0]);
            $used = trim($parts[1]);
            if ('' === $name || !is_numeric($used) || (float) $used <= 0) {
                continue;
            }
            $processes[] = new GpuProcess($name, (float) $used);
        }

        return $processes;
    }
}
