<?php

declare(strict_types=1);

namespace Crom\Scheduling;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Records when crom:publish-scheduled last ran (cron detection in Utilities).
 */
final class SchedulerHeartbeat
{
    public const KEY = 'crom.scheduler.heartbeat';

    public static function touch(): void
    {
        Cache::forever(self::KEY, Carbon::now()->toIso8601String());
    }

    public static function lastRun(): ?Carbon
    {
        $value = Cache::get(self::KEY);

        return $value ? Carbon::parse($value) : null;
    }

    /**
     * True when the scheduled command ran within the last few minutes.
     */
    public static function isActive(int $withinMinutes = 5): bool
    {
        $last = self::lastRun();

        return $last !== null && $last->gte(Carbon::now()->subMinutes($withinMinutes));
    }
}
