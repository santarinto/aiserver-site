<?php

namespace App\Service;

use App\Adapter\StatusApiAdapter;
use App\Adapter\V1HealthAdapter;
use App\Dto\HardwareSummary;
use App\Dto\SnapshotBlock;
use App\Dto\SnapshotStatus;
use App\Hardware\GpuProcessSourceInterface;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Cache\CacheItemPoolInterface;
use Throwable;

final class HardwareService
{
    public const int CACHE_TTL_SECONDS = 30;
    private const string CACHE_KEY = 'hardware_summary';

    public function __construct(
        private readonly StatusApiAdapter $statusApiAdapter,
        private readonly V1HealthAdapter $healthAdapter,
        private readonly GpuProcessSourceInterface $processSource,
        private readonly CacheItemPoolInterface $cache,
    ) {
    }

    public function current(): HardwareSummary
    {
        $item = $this->cache->getItem(self::CACHE_KEY);
        if ($item->isHit()) {
            $cached = $item->get();
            if (is_array($cached)) {
                return $this->fromArray($cached);
            }
        }

        try {
            $block = $this->statusApiAdapter->fetch();
        } catch (Throwable) {
            $block = null;
        }

        $data = null !== $block && SnapshotStatus::Ok === $block->status && is_array($block->data)
            ? $block->data
            : null;

        $gpusLabel = null;
        $usedMiB = null;
        $totalMiB = null;
        $freeMiB = null;
        if (null !== $data) {
            [$gpusLabel, $usedMiB, $totalMiB, $freeMiB] = $this->parseVram($data);
        }

        try {
            $processes = $this->processSource->fetchProcesses();
        } catch (Throwable) {
            $processes = [];
        }
        [$largestName, $largestUsedMiB] = $this->largestProcess($processes);

        if (null === $largestName && null !== $data) {
            $model = $data['model_label'] ?? $data['model'] ?? null;
            if (is_string($model) && '' !== trim($model)) {
                $largestName = $this->safeLabel($model);
                $largestUsedMiB = $usedMiB;
            }
        }

        if (null === $largestName) {
            [$largestName, $largestUsedMiB] = $this->fallbackOccupant();
            if (null !== $largestName && null === $largestUsedMiB) {
                $largestUsedMiB = $usedMiB;
            }
        }

        $summary = new HardwareSummary(
            $gpusLabel,
            $usedMiB,
            $totalMiB,
            $freeMiB,
            $largestName,
            $largestUsedMiB,
        );

        $item->set($this->toArray($summary))->expiresAfter(self::CACHE_TTL_SECONDS);
        try {
            $this->cache->save($item);
        } catch (Throwable) {
            // A cache failure must not hide the hardware summary for this request.
        }

        return $summary;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{0: ?string, 1: ?float, 2: ?float, 3: ?float}
     */
    private function parseVram(array $data): array
    {
        $vram = $data['vram'] ?? null;
        if (!is_array($vram) || [] === $vram) {
            return [null, null, null, null];
        }

        $names = [];
        $used = 0.0;
        $total = 0.0;
        $hasUsed = false;
        $hasTotal = false;
        $cardCount = 0;

        foreach ($vram as $card) {
            if (!is_array($card)) {
                continue;
            }
            ++$cardCount;
            $name = $card['name'] ?? null;
            if (is_string($name) && '' !== trim($name)) {
                $names[] = $this->safeLabel($name);
            }
            $cardUsed = $card['used_mib'] ?? null;
            $cardTotal = $card['total_mib'] ?? null;
            if (is_numeric($cardUsed)) {
                $used += max(0.0, (float) $cardUsed);
                $hasUsed = true;
            }
            if (is_numeric($cardTotal)) {
                $total += max(0.0, (float) $cardTotal);
                $hasTotal = true;
            }
        }

        $label = null;
        $uniqueNames = array_values(array_unique(array_filter($names, static fn (string $v): bool => '' !== $v)));
        if (1 === count($uniqueNames)) {
            $label = $cardCount > 1 ? sprintf('%d × %s', $cardCount, $uniqueNames[0]) : $uniqueNames[0];
        } elseif (count($uniqueNames) > 1) {
            $label = implode(' + ', $uniqueNames);
        } elseif ($cardCount > 0) {
            $label = sprintf('%d GPU', $cardCount);
        }

        if (!$hasUsed || !$hasTotal) {
            return [$label, null, null, null];
        }

        return [$label, $used, $total, max(0.0, $total - $used)];
    }

    /**
     * @param list<\App\Hardware\GpuProcess> $processes
     *
     * @return array{0: ?string, 1: ?float}
     */
    private function largestProcess(array $processes): array
    {
        $byName = [];
        foreach ($processes as $process) {
            $name = $this->safeProcessName($process->processName);
            if ('' === $name) {
                continue;
            }
            $byName[$name] = ($byName[$name] ?? 0.0) + max(0.0, $process->usedMiB);
        }

        if ([] === $byName) {
            return [null, null];
        }

        arsort($byName);
        $name = (string) array_key_first($byName);

        return [$name, $byName[$name]];
    }

    /**
     * When /status/api reports no active model (for example during a benchmark)
     * and nvidia-smi is unavailable in the web process, name the maintenance
     * window without exposing its internal reason or client.
     *
     * @return array{0: ?string, 1: ?float}
     */
    private function fallbackOccupant(): array
    {
        try {
            $health = $this->healthAdapter->fetch();
        } catch (Throwable) {
            return [null, null];
        }

        if (SnapshotStatus::Ok !== $health->status || !is_array($health->data)) {
            return [null, null];
        }

        $data = $health->data;
        $maintenance = is_array($data['maintenance'] ?? null) ? $data['maintenance'] : [];
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        foreach (['global', 'chat'] as $scope) {
            $window = is_array($maintenance[$scope] ?? null) ? $maintenance[$scope] : null;
            if (null !== $window && $this->isActive($window, $now)) {
                return ['Прогон или бенчмарк', null];
            }
        }

        $backends = is_array($data['backends'] ?? null) ? $data['backends'] : [];
        $chat = is_array($backends['chat'] ?? null) ? $backends['chat'] : [];
        $model = $chat['model'] ?? null;
        if (is_string($model) && '' !== trim($model) && true === ($chat['resident'] ?? false)) {
            return [$this->safeLabel(basename(str_replace('\\', '/', $model))), null];
        }

        return [null, null];
    }

    /**
     * @param array<string, mixed> $window
     */
    private function isActive(array $window, DateTimeImmutable $now): bool
    {
        $until = $window['until'] ?? null;
        if (!is_string($until) || '' === trim($until)) {
            return true;
        }

        try {
            return new DateTimeImmutable($until) > $now;
        } catch (Throwable) {
            return true;
        }
    }

    private function safeProcessName(string $raw): string
    {
        $base = basename(str_replace('\\', '/', trim($raw)));
        $safe = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '_', $base), '._-');

        return $this->clamp($safe);
    }

    private function safeLabel(string $raw): string
    {
        $clean = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $raw));
        $clean = str_replace(['/', '\\'], ' ', $clean);
        $clean = trim((string) preg_replace('/\s+/', ' ', $clean));

        return $this->clamp($clean);
    }

    private function clamp(string $value): string
    {
        if (strlen($value) > 48) {
            return substr($value, 0, 45).'...';
        }

        return $value;
    }

    /**
     * @return array<string, mixed>
     */
    private function toArray(HardwareSummary $summary): array
    {
        return [
            'gpus_label' => $summary->gpusLabel,
            'used_mib' => $summary->usedMiB,
            'total_mib' => $summary->totalMiB,
            'free_mib' => $summary->freeMiB,
            'largest_name' => $summary->largestName,
            'largest_used_mib' => $summary->largestUsedMiB,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function fromArray(array $data): HardwareSummary
    {
        return new HardwareSummary(
            is_string($data['gpus_label'] ?? null) ? $data['gpus_label'] : null,
            is_numeric($data['used_mib'] ?? null) ? (float) $data['used_mib'] : null,
            is_numeric($data['total_mib'] ?? null) ? (float) $data['total_mib'] : null,
            is_numeric($data['free_mib'] ?? null) ? (float) $data['free_mib'] : null,
            is_string($data['largest_name'] ?? null) ? $data['largest_name'] : null,
            is_numeric($data['largest_used_mib'] ?? null) ? (float) $data['largest_used_mib'] : null,
        );
    }
}
