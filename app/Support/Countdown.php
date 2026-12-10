<?php

namespace App\Support;

/**
 * Formats the time left until a file is deleted. Mirrored in resources/js/countdown.js; keep both in sync.
 */
final class Countdown
{
    /**
     * Short form for the meter: "23 h 58 m", "7 m", "< 1 m", or "Expired" once the time is up
     * (an expired file the sweep has not removed yet).
     */
    public static function short(int $seconds): string
    {
        if ($seconds <= 0) {
            return 'Expired';
        }

        if ($seconds < 60) {
            return '< 1 m';
        }

        [$hours, $minutes] = self::split($seconds);

        return $hours > 0
            ? sprintf('%d h %02d m', $hours, $minutes)
            : sprintf('%d m', $minutes);
    }

    /**
     * Sentence for screen readers (`aria-valuetext`): "Deleted in 1 hour 40 minutes".
     */
    public static function long(int $seconds): string
    {
        if ($seconds <= 0) {
            return 'Expired, deletion pending';
        }

        if ($seconds < 60) {
            return 'Deleted in less than a minute';
        }

        [$hours, $minutes] = self::split($seconds);

        $parts = [];
        if ($hours > 0) {
            $parts[] = $hours.' '.($hours === 1 ? 'hour' : 'hours');
        }
        if ($minutes > 0 || $hours === 0) {
            $parts[] = $minutes.' '.($minutes === 1 ? 'minute' : 'minutes');
        }

        return 'Deleted in '.implode(' ', $parts);
    }

    /**
     * Whole hours and the remaining whole minutes; partial minutes are dropped.
     *
     * @return array{int, int}
     */
    private static function split(int $seconds): array
    {
        $totalMinutes = intdiv($seconds, 60);

        return [intdiv($totalMinutes, 60), $totalMinutes % 60];
    }
}
