<?php

namespace Tests\Feature;

use App\View\Components\LifespanMeter;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class LifespanMeterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['files.retention_minutes' => 1440]);
        $this->freezeSecond();
    }

    private function meterFor(Carbon $expiresAt, ?int $retentionMinutes = null): LifespanMeter
    {
        return new LifespanMeter($expiresAt, $retentionMinutes);
    }

    public function test_percent_is_the_share_of_retention_left(): void
    {
        $this->assertSame(100.0, $this->meterFor(now()->addDay())->percent());
        $this->assertSame(50.0, $this->meterFor(now()->addHours(12))->percent());
        $this->assertEqualsWithDelta(6.25, $this->meterFor(now()->addMinutes(90))->percent(), 0.0001);
        $this->assertSame(0.0, $this->meterFor(now()->subMinute())->percent());
    }

    public function test_percent_uses_the_given_retention(): void
    {
        $this->assertSame(50.0, $this->meterFor(now()->addMinutes(30), retentionMinutes: 60)->percent());
    }

    public function test_it_turns_low_at_or_below_a_quarter_left(): void
    {
        $this->assertFalse($this->meterFor(now()->addHours(6)->addSecond())->isLow());
        $this->assertTrue($this->meterFor(now()->addHours(6))->isLow(), 'exactly 25% left is low');
        $this->assertTrue($this->meterFor(now()->addMinutes(7))->isLow());
        $this->assertTrue($this->meterFor(now()->subSecond())->isLow());
    }

    public function test_it_renders_an_accessible_meter_with_the_countdown(): void
    {
        $expiresAt = now()->addHours(23)->addMinutes(58)->addSeconds(30);

        $this->blade('<x-lifespan-meter :expires-at="$expiresAt" />', ['expiresAt' => $expiresAt])
            ->assertSee('role="meter"', false)
            ->assertSee('aria-valuemin="0"', false)
            ->assertSee('aria-valuemax="100"', false)
            ->assertSee('aria-valuenow="100"', false)
            ->assertSee('aria-valuetext="Deleted in 23 hours 58 minutes"', false)
            ->assertSee('data-expires-at="'.$expiresAt->toIso8601String().'"', false)
            ->assertSee('data-retention-seconds="86400"', false)
            ->assertSee('23 h 58 m')
            ->assertDontSee('eph-meter--low');
    }

    public function test_it_renders_the_fill_width(): void
    {
        $this->blade('<x-lifespan-meter :expires-at="$at" />', ['at' => now()->addHours(18)])
            ->assertSee('style="width: 75%"', false);
    }

    public function test_a_low_meter_is_orange_and_counts_minutes_under_an_hour(): void
    {
        $this->blade('<x-lifespan-meter :expires-at="$at" class="extra" />', ['at' => now()->addMinutes(7)->addSeconds(20)])
            ->assertSee('class="eph-meter eph-meter--low extra"', false)
            ->assertSee('7 m')
            ->assertSee('aria-valuenow="1"', false)
            ->assertSee('aria-valuetext="Deleted in 7 minutes"', false)
            // 0.5% left still shows a visible sliver.
            ->assertSee('style="width: 2%"', false);
    }

    public function test_an_expired_but_unswept_file_shows_expired_and_an_empty_bar(): void
    {
        $this->blade('<x-lifespan-meter :expires-at="$at" />', ['at' => now()->subMinutes(3)])
            ->assertSee('eph-meter--low', false)
            ->assertSee('Expired')
            ->assertSee('aria-valuenow="0"', false)
            ->assertSee('aria-valuetext="Expired, deletion pending"', false)
            ->assertSee('style="width: 0%"', false);
    }

    public function test_under_a_minute_left(): void
    {
        $this->blade('<x-lifespan-meter :expires-at="$at" />', ['at' => now()->addSeconds(40)])
            ->assertSee('&lt; 1 m', false)
            ->assertSee('Deleted in less than a minute');
    }
}
