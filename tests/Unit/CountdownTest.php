<?php

namespace Tests\Unit;

use App\Support\Countdown;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CountdownTest extends TestCase
{
    /**
     * @return array<string, array{int, string}>
     */
    public static function shortCases(): array
    {
        return [
            'full day' => [24 * 3600, '24 h 00 m'],
            'just after upload' => [24 * 3600 - 90, '23 h 58 m'],
            'single-digit minutes are padded' => [4 * 3600 + 60, '4 h 01 m'],
            'exactly one hour' => [3600, '1 h 00 m'],
            'under an hour' => [59 * 60 + 59, '59 m'],
            'a few minutes' => [7 * 60 + 30, '7 m'],
            'one minute' => [60, '1 m'],
            'under a minute' => [59, '< 1 m'],
            'one second' => [1, '< 1 m'],
            'expired but not swept yet' => [0, 'Expired'],
            'past expiry' => [-300, 'Expired'],
            'retention longer than a day' => [47 * 3600 + 5 * 60, '47 h 05 m'],
        ];
    }

    #[DataProvider('shortCases')]
    public function test_short_form(int $seconds, string $expected): void
    {
        $this->assertSame($expected, Countdown::short($seconds));
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function longCases(): array
    {
        return [
            'hours and minutes' => [3600 + 40 * 60, 'Deleted in 1 hour 40 minutes'],
            'plural hours, single minute' => [23 * 3600 + 60, 'Deleted in 23 hours 1 minute'],
            'whole hours' => [2 * 3600, 'Deleted in 2 hours'],
            'under an hour' => [7 * 60 + 59, 'Deleted in 7 minutes'],
            'one minute' => [60, 'Deleted in 1 minute'],
            'under a minute' => [30, 'Deleted in less than a minute'],
            'expired but not swept yet' => [0, 'Expired, deletion pending'],
            'past expiry' => [-1, 'Expired, deletion pending'],
        ];
    }

    #[DataProvider('longCases')]
    public function test_long_form(int $seconds, string $expected): void
    {
        $this->assertSame($expected, Countdown::long($seconds));
    }
}
