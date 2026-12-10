import * as bootstrap from 'bootstrap';
import $ from 'jquery';
import {
    buildLifespanMeter,
    describeCountdown,
    formatCountdown,
    meterState,
    refreshMeters,
    startMeterClock,
} from './countdown';

window.bootstrap = bootstrap;
window.$ = window.jQuery = $;

// Dark only. The server already renders data-bs-theme="dark"; this keeps it if anything resets the attribute.
document.documentElement.dataset.bsTheme = 'dark';

// Send the CSRF token and ask for JSON errors on every AJAX request.
$.ajaxSetup({
    headers: {
        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
        Accept: 'application/json',
    },
});

/**
 * Change the active-file count in the shell's navigation (after an upload or a delete).
 *
 * @param {number} delta e.g. 1 after an upload, -1 after a delete
 */
function adjustActiveFileCount(delta) {
    $('[data-active-file-count]').each(function () {
        const next = Math.max(0, Number($(this).attr('data-active-file-count')) + delta);
        $(this).attr('data-active-file-count', next).find('[data-count-value]').text(next);
    });
}

// Shared helpers for the page scripts (upload.js, files.js).
window.Ephemera = {
    formatCountdown,
    describeCountdown,
    meterState,
    refreshMeters,
    buildLifespanMeter,
    adjustActiveFileCount,
};

startMeterClock();

const TOAST_ICONS = {
    success: 'bi-check-circle eph-snack__icon--success',
    danger: 'bi-exclamation-circle',
    warning: 'bi-exclamation-circle',
    info: 'bi-info-circle',
};

/**
 * Show a snackbar (a restyled Bootstrap toast) in the bottom-left corner.
 * The variant sets the icon and whether it stays: errors stay until closed, the rest hide after 4 s.
 *
 * Pass the file name in `options.name` when the message quotes it: the message then stays on one line and only
 * the name is cut short with an ellipsis, so "“Very long … name.pdf” deleted" keeps its verb.
 * `options.detail` (e.g. an error's reason) goes on its own line(s) below and is never cut short.
 *
 * @param {string} message plain text (not HTML)
 * @param {'success'|'danger'|'warning'|'info'} variant
 * @param {{ name?: string, detail?: string }} [options]
 */
window.showToast = function (message, variant = 'success', { name, detail } = {}) {
    const isError = variant === 'danger';
    const $text = $('<div class="eph-snack__text"></div>');
    const at = name ? message.indexOf(name) : -1;

    if (at === -1) {
        $text.text(message);
    } else {
        $text.addClass('eph-snack__text--name').append(
            $('<span></span>').text(message.slice(0, at)),
            $('<span class="eph-snack__name"></span>').text(name),
            $('<span></span>').text(message.slice(at + name.length)),
        );
    }

    const $body = detail
        ? $('<div class="eph-snack__body"></div>').append($text, $('<div class="eph-snack__detail"></div>').text(detail))
        : $text;

    const $toast = $('<div class="toast eph-snack" aria-atomic="true"></div>')
        .attr('role', isError ? 'alert' : 'status')
        .attr('data-variant', variant)
        .append(
            $('<i class="bi eph-snack__icon" aria-hidden="true"></i>').addClass(TOAST_ICONS[variant] ?? TOAST_ICONS.info),
            $body,
            '<button type="button" class="eph-snack__close" data-bs-dismiss="toast" aria-label="Dismiss"><i class="bi bi-x-lg" aria-hidden="true"></i></button>',
        );

    $('#toast-container').append($toast);
    $toast.on('hidden.bs.toast', () => $toast.remove());
    bootstrap.Toast.getOrCreateInstance($toast[0], { autohide: !isError, delay: 4000 }).show();
};
