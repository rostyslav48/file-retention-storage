<?php

namespace App\Support;

use Carbon\CarbonInterval;

/**
 * The configured retention period (`files.retention_minutes`).
 */
final class Retention
{
    public static function minutes(): int
    {
        return config()->integer('files.retention_minutes');
    }

    public static function seconds(): int
    {
        return self::minutes() * 60;
    }

    /**
     * Human label: "24 hours", "90 minutes". Whole hours read as hours, not "1 day".
     */
    public static function label(?int $minutes = null): string
    {
        $minutes ??= self::minutes();

        $interval = $minutes % 60 === 0
            ? CarbonInterval::hours(intdiv($minutes, 60))
            : CarbonInterval::minutes($minutes);

        return $interval->forHumans();
    }
}
