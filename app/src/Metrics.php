<?php

declare(strict_types=1);

namespace App;

use Prometheus\CollectorRegistry;
use Prometheus\Storage\APCng;

/**
 * Единая точка доступа к метрикам приложения.
 *
 * Метрики включаются только вместе со стеком мониторинга (APP_METRICS_ENABLED=1
 * задаётся в compose.monitoring.yaml). В базовом окружении все методы — no-op,
 * поэтому код приложения можно инструментировать, не думая, запущен ли сейчас Prometheus.
 *
 * Все бизнес-метрики канбан-доски имеют префикс kanban_ и пишутся через safely():
 * сбой хранилища метрик никогда не должен ронять пользовательский запрос.
 */
final class Metrics
{
    private const NS = 'kanban';

    private static ?CollectorRegistry $registry = null;

    public static function enabled(): bool
    {
        return getenv('APP_METRICS_ENABLED') === '1'
            && extension_loaded('apcu')
            && apcu_enabled();
    }

    public static function registry(): CollectorRegistry
    {
        // APCng — хранилище в общей памяти APCu, общей для всех воркеров php-fpm
        // (зачем оно вообще нужно — см. комментарий в docker/php/Dockerfile).
        // Точность 6 знаков: суммы гистограмм хранятся как целые числа, и при
        // точности по умолчанию (3, т.е. миллисекунды) быстрые запросы округлялись бы в ноль.
        // Стандартную метрику php_info отключаем — она бы перезаписывалась на каждый запрос
        return self::$registry ??= new CollectorRegistry(new APCng(decimalPrecision: 6), false);
    }

    /**
     * Базовая бизнес-метрика стенда: сколько записей создали пользователи.
     */
    public static function noteCreated(): void
    {
        self::safely(static function (): void {
            self::registry()
                ->getOrRegisterCounter('app', 'notes_created_total', 'Количество созданных записей')
                ->inc();
        });
    }

    /** Карточка успешно создана. */
    public static function cardCreated(): void
    {
        self::safely(static function (): void {
            self::registry()
                ->getOrRegisterCounter(self::NS, 'cards_created_total', 'Количество созданных карточек')
                ->inc();
        });
    }

    /** Карточка удалена с доски. */
    public static function cardDeleted(): void
    {
        self::safely(static function (): void {
            self::registry()
                ->getOrRegisterCounter(self::NS, 'cards_deleted_total', 'Количество удалённых карточек')
                ->inc();
        });
    }

    /**
     * Карточка перенесена в колонку $toColumn.
     * Метка — название колонки: их на доске фиксированное число (3), кардинальность ограничена.
     */
    public static function cardMoved(string $toColumn): void
    {
        self::safely(static function () use ($toColumn): void {
            self::registry()
                ->getOrRegisterCounter(self::NS, 'cards_moved_total', 'Количество переносов карточек между колонками', ['to_column'])
                ->inc([$toColumn]);
        });
    }

    /**
     * «Тихая» ошибка: пользователь получил отказ, но HTTP-статус не 5xx,
     * поэтому HighErrorRate её не видит.
     * operation: create_card | move_card | delete_card | load_board
     * reason:    validation | not_found | db_error
     */
    public static function businessError(string $operation, string $reason): void
    {
        self::safely(static function () use ($operation, $reason): void {
            self::registry()
                ->getOrRegisterCounter(
                    self::NS,
                    'business_errors_total',
                    'Бизнес-ошибки и ошибки валидации операций с карточками',
                    ['operation', 'reason'],
                )
                ->inc([$operation, $reason]);
        });
    }

    /** Время SQL-операции Eloquent, измеренное со стороны PHP. operation: select | insert | update | delete */
    public static function observeDbQuery(string $operation, float $durationSeconds): void
    {
        self::safely(static function () use ($operation, $durationSeconds): void {
            self::registry()
                ->getOrRegisterHistogram(
                    self::NS,
                    'db_query_duration_seconds',
                    'Длительность SQL-операций Eloquent, секунды',
                    ['operation'],
                    [0.001, 0.0025, 0.005, 0.01, 0.025, 0.05, 0.1, 0.25, 0.5, 1.0, 2.5],
                )
                ->observe($durationSeconds, [$operation]);
        });
    }

    /** @param array<string, int> $countsByColumn название колонки => число карточек */
    public static function updateCardsByColumnGauge(array $countsByColumn): void
    {
        self::safely(static function () use ($countsByColumn): void {
            $gauge = self::registry()->getOrRegisterGauge(
                self::NS,
                'cards_by_column',
                'Текущее число карточек в каждой колонке доски',
                ['column'],
            );

            foreach ($countsByColumn as $columnTitle => $count) {
                $gauge->set((float) $count, [(string) $columnTitle]);
            }
        });
    }

    /**
     * Метрики не должны ломать приложение: если хранилище недоступно или переполнено,
     * запрос пользователя всё равно должен отработать — теряем только точку на графике.
     */
    public static function safely(callable $fn): void
    {
        if (!self::enabled()) {
            return;
        }

        try {
            $fn();
        } catch (\Throwable $e) {
            error_log('metrics: ' . $e->getMessage());
        }
    }
}
