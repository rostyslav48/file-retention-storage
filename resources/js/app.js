// Turbo Drive: links (navigation, pager) swap the page body instead of loading a new document. The layout's head and
// this bundle stay, so every page's module is imported here and set up by the page marker (`<body data-page>`),
// whichever page was opened first. See "Page lifecycle" at the end.
import '@hotwired/turbo';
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
import { initFilesPage } from './files';
import { initUploadPage, initUploadPanel } from './upload';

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
 * `options.icon` replaces the variant's icon, e.g. 'bi-clock-history eph-snack__icon--fuse' for a file that expired.
 *
 * @param {string} message plain text (not HTML)
 * @param {'success'|'danger'|'warning'|'info'} variant
 * @param {{ name?: string, detail?: string, icon?: string }} [options]
 */
window.showToast = function (message, variant = 'success', { name, detail, icon } = {}) {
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
            $('<i class="bi eph-snack__icon" aria-hidden="true"></i>').addClass(icon ?? TOAST_ICONS[variant] ?? TOAST_ICONS.info),
            $body,
            '<button type="button" class="eph-snack__close" data-bs-dismiss="toast" aria-label="Dismiss"><i class="bi bi-x-lg" aria-hidden="true"></i></button>',
        );

    $('#toast-container').append($toast);
    $toast.on('hidden.bs.toast', () => $toast.remove());
    bootstrap.Toast.getOrCreateInstance($toast[0], { autohide: !isError, delay: 4000 }).show();
};

/* ---------------------------------------------------------------- Turbo Drive */

// File downloads redirect to storage (a presigned URL with `Content-Disposition: attachment`): let the browser follow
// them as before instead of Turbo fetching them as a page.
const DOWNLOAD_PATH = /^\/files\/[^/]+\/download$/;
document.addEventListener('turbo:click', (event) => {
    if (DOWNLOAD_PATH.test(new URL(event.detail.url).pathname)) {
        event.preventDefault();
    }
});

// The shell's active item switches as soon as a visit starts; the old page stays until the new one is swapped in.
document.addEventListener('turbo:visit', (event) => {
    const path = new URL(event.detail.url).pathname;
    document.querySelectorAll('.eph-nav, .eph-tab').forEach((link) => {
        const active = new URL(link.href).pathname === path;
        link.classList.toggle('is-active', active);
        if (active) {
            link.setAttribute('aria-current', 'page');
        } else {
            link.removeAttribute('aria-current');
        }
    });
});

/* ---------------------------------------------------------------- Page lifecycle (Turbo Drive) */

// One init per page; each returns its teardown. Shared, long-lived things (the meter clock, the upload panel and the
// snackbars, both `data-turbo-permanent`) are set up once above and are not part of this.
const PAGES = {
    upload: initUploadPage,
    files: initFilesPage,
};

// The body the current page script was set up for, and its teardown.
let pageBody = null;
let teardownPage = null;

function startPage() {
    if (pageBody === document.body) {
        return;
    }
    stopPage();
    pageBody = document.body;
    teardownPage = PAGES[document.body.dataset.page]?.() ?? null;
}

/**
 * Unbind the page script, close its dialog and stop its timers, before Turbo caches or replaces the page.
 * Returns a promise while the dialog is still finishing a transition (see initDeleteDialog()).
 */
function stopPage() {
    const teardown = teardownPage;
    pageBody = null;
    teardownPage = null;

    return teardown?.();
}

initUploadPanel();
// The first page is set up at once: Turbo's first `turbo:load` only comes after the window's load event.
startPage();
document.addEventListener('turbo:load', startPage);
document.addEventListener('turbo:before-cache', () => stopPage());
// A dialog caught fading in or out: the next page is shown once it has closed (at most ~450ms). Kept so that a
// second visit started meanwhile (Back pressed twice) waits for it too.
let dialogClosing = null;
document.addEventListener('turbo:before-render', (event) => {
    const closing = stopPage() ?? dialogClosing;
    if (closing) {
        dialogClosing = closing;
        event.preventDefault();
        closing.then(() => {
            if (dialogClosing === closing) {
                dialogClosing = null;
            }
            event.detail.resume();
        });
    }
});

