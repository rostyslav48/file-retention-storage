<?php

namespace App\View\Components;

use App\Support\Countdown;
use App\Support\Retention;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\View\Component;

/**
 * A file's remaining life: a 4px bar plus a countdown, refreshed once a minute by resources/js/countdown.js.
 *
 * Usage: <x-lifespan-meter :expires-at="$file->expires_at" />
 */
class LifespanMeter extends Component
{
    /** At or below this share of the retention period left the meter turns "fuse" orange. */
    public const LOW_PERCENT = 25;

    /** Smallest visible fill while any time is left, so a nearly expired file still shows a sliver. */
    private const MIN_VISIBLE_PERCENT = 2;

    public readonly int $secondsLeft;

    public readonly int $retentionSeconds;

    public function __construct(public readonly CarbonInterface $expiresAt, ?int $retentionMinutes = null)
    {
        $this->retentionSeconds = max(1, ($retentionMinutes ?? Retention::minutes()) * 60);
        $this->secondsLeft = max(0, (int) floor(Carbon::now()->diffInSeconds($expiresAt, false)));
    }

    /**
     * Share of the retention period still left, 0–100.
     */
    public function percent(): float
    {
        return min(100.0, $this->secondsLeft / $this->retentionSeconds * 100);
    }

    public function isLow(): bool
    {
        return $this->percent() <= self::LOW_PERCENT;
    }

    /**
     * CSS width of the fill.
     */
    public function width(): string
    {
        $percent = $this->percent();
        if ($percent > 0) {
            $percent = max($percent, self::MIN_VISIBLE_PERCENT);
        }

        return round($percent, 2).'%';
    }

    public function label(): string
    {
        return Countdown::short($this->secondsLeft);
    }

    public function description(): string
    {
        return Countdown::long($this->secondsLeft);
    }

    public function render(): View
    {
        return view('components.lifespan-meter');
    }
}
