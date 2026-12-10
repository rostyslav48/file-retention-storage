{{-- Markup mirrored by buildLifespanMeter() in resources/js/countdown.js; keep both in sync. --}}
<div {{ $attributes->class(['eph-meter', 'eph-meter--low' => $isLow()]) }}
     data-lifespan-meter
     data-expires-at="{{ $expiresAt->toIso8601String() }}"
     data-retention-seconds="{{ $retentionSeconds }}">
    <div class="eph-meter__track" role="meter" aria-label="Time left"
         aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ (int) round($percent()) }}"
         aria-valuetext="{{ $description() }}">
        <div class="eph-meter__fill" style="width: {{ $width() }}"></div>
    </div>
    <span class="eph-meter__time" aria-hidden="true">{{ $label() }}</span>
</div>
