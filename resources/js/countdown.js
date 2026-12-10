// Countdown and lifespan meter helpers. Mirrors App\Support\Countdown and App\View\Components\LifespanMeter
// (resources/views/components/lifespan-meter.blade.php); keep both sides in sync.

export const LOW_PERCENT = 25;
const MIN_VISIBLE_PERCENT = 2;

function split(seconds) {
    const totalMinutes = Math.floor(seconds / 60);

    return [Math.floor(totalMinutes / 60), totalMinutes % 60];
}

/** "23 h 58 m", "7 m", "< 1 m", or "Expired". */
export function formatCountdown(seconds) {
    if (seconds <= 0) {
        return 'Expired';
    }
    if (seconds < 60) {
        return '< 1 m';
    }

    const [hours, minutes] = split(seconds);

    return hours > 0 ? `${hours} h ${String(minutes).padStart(2, '0')} m` : `${minutes} m`;
}

/** "Deleted in 1 hour 40 minutes", for aria-valuetext. */
export function describeCountdown(seconds) {
    if (seconds <= 0) {
        return 'Expired, deletion pending';
    }
    if (seconds < 60) {
        return 'Deleted in less than a minute';
    }

    const [hours, minutes] = split(seconds);
    const parts = [];
    if (hours > 0) {
        parts.push(`${hours} ${hours === 1 ? 'hour' : 'hours'}`);
    }
    if (minutes > 0 || hours === 0) {
        parts.push(`${minutes} ${minutes === 1 ? 'minute' : 'minutes'}`);
    }

    return `Deleted in ${parts.join(' ')}`;
}

/**
 * Everything a meter shows for a file expiring at `expiresAt`.
 *
 * @param {string|number|Date} expiresAt ISO-8601 string, epoch ms or Date
 * @param {number} retentionSeconds the full retention period
 * @param {number} [now] epoch ms
 */
export function meterState(expiresAt, retentionSeconds, now = Date.now()) {
    const secondsLeft = Math.max(0, Math.floor((new Date(expiresAt).getTime() - now) / 1000));
    const percent = Math.min(100, (secondsLeft / Math.max(1, retentionSeconds)) * 100);
    const width = percent > 0 ? Math.max(percent, MIN_VISIBLE_PERCENT) : 0;

    return {
        secondsLeft,
        percent,
        low: percent <= LOW_PERCENT,
        width: `${Math.round(width * 100) / 100}%`,
        label: formatCountdown(secondsLeft),
        description: describeCountdown(secondsLeft),
    };
}

/** Update one `[data-lifespan-meter]` element in place. */
export function refreshMeter(el, now = Date.now()) {
    const state = meterState(el.dataset.expiresAt, Number(el.dataset.retentionSeconds), now);
    const track = el.querySelector('.eph-meter__track');

    el.classList.toggle('eph-meter--low', state.low);
    track.setAttribute('aria-valuenow', String(Math.round(state.percent)));
    track.setAttribute('aria-valuetext', state.description);
    el.querySelector('.eph-meter__fill').style.width = state.width;
    el.querySelector('.eph-meter__time').textContent = state.label;

    return state;
}

export function refreshMeters(root = document) {
    root.querySelectorAll('[data-lifespan-meter]').forEach((el) => refreshMeter(el));
}

/**
 * Build a meter element with the same markup as <x-lifespan-meter>, e.g. for a row added from upload JSON.
 *
 * @param {string} expiresAt ISO-8601
 * @param {number} [retentionSeconds] defaults to the shell's `data-retention-seconds`
 */
export function buildLifespanMeter(expiresAt, retentionSeconds = Number(document.body.dataset.retentionSeconds)) {
    const el = document.createElement('div');
    el.className = 'eph-meter';
    el.dataset.lifespanMeter = '';
    el.dataset.expiresAt = expiresAt;
    el.dataset.retentionSeconds = String(retentionSeconds);

    const track = document.createElement('div');
    track.className = 'eph-meter__track';
    track.setAttribute('role', 'meter');
    track.setAttribute('aria-label', 'Time left');
    track.setAttribute('aria-valuemin', '0');
    track.setAttribute('aria-valuemax', '100');

    const fill = document.createElement('div');
    fill.className = 'eph-meter__fill';
    track.append(fill);

    const time = document.createElement('span');
    time.className = 'eph-meter__time';
    time.setAttribute('aria-hidden', 'true');

    el.append(track, time);
    refreshMeter(el);

    return el;
}

/** Refresh every meter once a minute, and when the page comes back from the back/forward cache. */
export function startMeterClock() {
    refreshMeters();
    window.setInterval(() => refreshMeters(), 60 * 1000);
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            refreshMeters();
        }
    });
}
