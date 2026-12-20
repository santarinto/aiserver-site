<?php

namespace App\Service;

use App\Adapter\V1HealthAdapter;
use App\Dto\ServerStatus;
use App\Dto\SnapshotBlock;
use App\Dto\SnapshotStatus;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Cache\CacheItemPoolInterface;
use Throwable;

final class ServerStatusService
{
    public const int CACHE_TTL_SECONDS = 15;
    private const string CACHE_KEY = 'server_status';

    public function __construct(
        private readonly V1HealthAdapter $healthAdapter,
        private readonly CacheItemPoolInterface $cache,
    ) {
    }

    public function current(?DateTimeImmutable $now = null): ServerStatus
    {
        $now = ($now ?? new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('UTC'));

        $item = $this->cache->getItem(self::CACHE_KEY);
        if ($item->isHit()) {
            $cached = $item->get();
            if (is_array($cached) && is_string($cached['state'] ?? null) && is_string($cached['label'] ?? null)) {
                return new ServerStatus(
                    $cached['state'],
                    $cached['label'],
                    is_string($cached['detail'] ?? null) ? $cached['detail'] : '',
                );
            }
        }

        $status = $this->derive($this->healthAdapter->fetch(), $now);

        $item->set([
            'state' => $status->state,
            'label' => $status->label,
            'detail' => $status->detail,
        ])->expiresAfter(self::CACHE_TTL_SECONDS);
        try {
            $this->cache->save($item);
        } catch (Throwable) {
            // A cache failure must not hide the status for this request.
        }

        return $status;
    }

    private function derive(SnapshotBlock $block, DateTimeImmutable $now): ServerStatus
    {
        if (SnapshotStatus::Ok !== $block->status || !is_array($block->data)) {
            return new ServerStatus(
                ServerStatus::UNKNOWN,
                'Статус неизвестен',
                'Источник статуса недоступен.',
            );
        }

        $data = $block->data;
        $maintenance = is_array($data['maintenance'] ?? null) ? $data['maintenance'] : [];
        $global = is_array($maintenance['global'] ?? null) ? $maintenance['global'] : null;
        if (null !== $global && $this->isActive($global, $now)) {
            return new ServerStatus(
                ServerStatus::BUSY,
                'Сервер занят',
                $this->maintenanceDetail('Идёт прогон или бенчмарк', $global),
            );
        }

        $chatMaintenance = is_array($maintenance['chat'] ?? null) ? $maintenance['chat'] : null;
        if (null !== $chatMaintenance && $this->isActive($chatMaintenance, $now)) {
            return new ServerStatus(
                ServerStatus::BUSY,
                'Сервер занят',
                $this->maintenanceDetail('Чат на обслуживании', $chatMaintenance),
            );
        }

        $health = $data['status'] ?? null;
        $backends = is_array($data['backends'] ?? null) ? $data['backends'] : [];
        $chat = is_array($backends['chat'] ?? null) ? $backends['chat'] : [];
        $chatState = $chat['state'] ?? null;

        if ('ok' === $health && (null === $chatState || 'ready' === $chatState)) {
            return new ServerStatus(
                ServerStatus::AVAILABLE,
                'Сервер доступен',
                'Готов принимать запросы.',
            );
        }

        if ('unknown' === $health && null === $chatState) {
            return new ServerStatus(
                ServerStatus::UNKNOWN,
                'Статус неизвестен',
                'Источник не сообщил состояние основной модели.',
            );
        }

        return new ServerStatus(
            ServerStatus::UNAVAILABLE,
            'Сервер недоступен',
            'Основная модель не готова принимать запросы.',
        );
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

    /**
     * @param array<string, mixed> $window
     */
    private function maintenanceDetail(string $prefix, array $window): string
    {
        $until = $window['until'] ?? null;
        if (!is_string($until) || '' === trim($until)) {
            return $prefix.'.';
        }

        try {
            $untilMoscow = (new DateTimeImmutable($until))
                ->setTimezone(new DateTimeZone('Europe/Moscow'))
                ->format('d.m.Y H:i');
        } catch (Throwable) {
            return $prefix.'.';
        }

        return sprintf('%s, окно до %s МСК.', $prefix, $untilMoscow);
    }
}
