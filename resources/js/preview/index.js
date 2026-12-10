// File preview popup (<x-preview-dialog>): PDF via pdf.js, loaded on first use. Word (DOCX) files have no preview yet:
// the popup shows its "Preview not available" state with the Word wording, and no document library or file bytes load.
//
//   import { initPreview, teardownPreview } from './preview';
//   initPreview();                       // on page load / turbo:load
//   window.Ephemera.preview.open({ uuid, name, mime, sizeLabel, expiresAt, contentUrl, downloadUrl, trigger });
//   teardownPreview();                   // on turbo:before-cache / turbo:before-render
//
// A 404 from the content URL means the file expired or was deleted meanwhile: the popup closes, focus goes back to the
// trigger, and `ephemera:preview-gone` ({ uuid, name, trigger }) is dispatched on document (and `onGone` is called) so
// the page can drop the row and show its snackbar. For a file without a preview, a HEAD to the content URL (one
// database lookup and one storage existence check on the server, no bytes) finds the same 404. This module never touches
// the page's rows.
import '../../css/preview.css';
import { meterState } from '../countdown';
import { clampPinch, fitScale, formatZoom, MAX_ZOOM, MIN_ZOOM, zoomInStep, zoomOutStep } from './zoom';

export const GONE_EVENT = 'ephemera:preview-gone';

const MOBILE_QUERY = '(max-width: 767.98px)';
const DOCX_MIME = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
const METER_REFRESH_MS = 60 * 1000;
// A4 portrait, for the loading skeleton before the real page size is known.
const SKELETON_RATIO = Math.SQRT2;

const loadPdfRenderer = () => import('./pdf').then((module) => module.createPdfRenderer);

class GoneError extends Error {}

/** The file is there, but this type has no preview (yet). */
class NoPreviewError extends Error {}

/** 'pdf', 'docx' or null, from the stored MIME type. Only 'pdf' has a preview; 'docx' picks the header icon and the wording. */
function kindOf(mime) {
    const type = String(mime ?? '').toLowerCase();
    if (type === 'application/pdf') {
        return 'pdf';
    }

    return type === DOCX_MIME ? 'docx' : null;
}

/** Everything bound to the current dialog element; null when not initialised. */
let ui = null;
/** The file being previewed; null when closed. */
let session = null;

const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

function query(dialog) {
    const one = (name) => dialog.querySelector(`[data-preview-${name}]`);

    return {
        dialog,
        icon: one('icon'),
        title: one('title'),
        size: one('size'),
        meter: one('meter'),
        meterFill: one('meter-fill'),
        expiry: one('expiry'),
        downloads: [...dialog.querySelectorAll('[data-preview-download]')],
        close: one('close'),
        scroller: one('scroller'),
        pages: one('pages'),
        loading: one('loading'),
        loadingText: one('loading-text'),
        error: one('error'),
        errorText: one('error-text'),
        errorWord: one('error-word'),
        pill: one('pill'),
        prev: one('prev'),
        next: one('next'),
        page: one('page'),
        pageMobile: one('page-mobile'),
        zoomOut: one('zoom-out'),
        zoomIn: one('zoom-in'),
        zoom: one('zoom'),
        fit: one('fit'),
    };
}

// ---------------------------------------------------------------- header

function renderHeader(s) {
    const { icon, title, size, downloads } = ui;
    const extension = (s.kind ?? String(s.name).split('.').pop() ?? '').toUpperCase().slice(0, 4);

    icon.textContent = extension;
    icon.className = 'eph-ficon pv-head__icon';
    if (s.kind) {
        icon.classList.add(`eph-ficon--${s.kind}`);
    }
    if (extension.length > 3) {
        icon.classList.add('eph-ficon--long');
    }

    title.textContent = s.name;
    size.textContent = s.sizeLabel ?? '';
    downloads.forEach((link) => {
        link.href = s.downloadUrl;
        link.setAttribute('aria-label', `Download ${s.name}`);
    });
    // The error state's wording: Word files get "not available yet", anything else the generic text.
    ui.errorText.hidden = s.kind === 'docx';
    ui.errorWord.hidden = s.kind !== 'docx';
    refreshMeter(s);
}

function refreshMeter(s) {
    const retention = Number(s.retentionSeconds ?? document.body.dataset.retentionSeconds) || 24 * 3600;
    const state = meterState(s.expiresAt, retention);

    ui.meter.closest('.pv-head__meta').classList.toggle('is-low', state.low);
    ui.meter.setAttribute('aria-valuenow', String(Math.round(state.percent)));
    ui.meter.setAttribute('aria-valuetext', state.description);
    ui.meterFill.style.width = state.width;
    ui.expiry.textContent = state.secondsLeft > 0 ? `Deleted in ${state.label}` : 'Expired';
}

// ---------------------------------------------------------------- states

/** 'loading' | 'ready' | 'error' | 'idle' */
function setState(name) {
    const { dialog, loading, loadingText, error, pill } = ui;
    dialog.dataset.state = name;
    dialog.setAttribute('aria-busy', name === 'loading' ? 'true' : 'false');
    loading.hidden = name !== 'loading';
    // Set the text when it shows, so the status region announces it.
    loadingText.textContent = name === 'loading' ? 'Loading preview…' : '';
    error.hidden = name !== 'error';
    pill.hidden = name !== 'ready';
}

/** A grey page at fit width while the file loads, where the first real page will appear (no jump when it does). */
function showSkeleton() {
    const width = Math.max(0, availableWidth());
    const skeleton = document.createElement('div');
    skeleton.className = 'pv-skeleton';
    skeleton.setAttribute('aria-hidden', 'true');
    skeleton.style.width = `${Math.floor(width)}px`;
    skeleton.style.height = `${Math.floor(width * SKELETON_RATIO)}px`;
    skeleton.innerHTML = '<span style="width:30%"></span><span class="is-title" style="width:62%"></span><span></span>'
        + '<span></span><span style="width:84%"></span><span class="is-block"></span><span></span><span style="width:70%"></span>';
    ui.pages.replaceChildren(skeleton);
}

// ---------------------------------------------------------------- geometry

function isMobile() {
    return window.matchMedia(MOBILE_QUERY).matches;
}

/** Width a page may take at "fit": the viewer's inner width without padding (clientWidth already leaves out the scrollbar). */
function availableWidth() {
    const style = getComputedStyle(ui.scroller);

    return ui.scroller.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
}

function currentFit(s) {
    return fitScale(availableWidth(), s.renderer.naturalWidth);
}

/** Page boxes in the scroller's content coordinates. */
function pageBoxes(s) {
    const { scroller } = ui;
    const origin = scroller.getBoundingClientRect();

    return s.renderer.pageElements().map((el) => {
        const rect = el.getBoundingClientRect();

        return {
            top: rect.top - origin.top + scroller.scrollTop,
            height: rect.height,
        };
    });
}

/** The page under the middle of the viewer, and where in it, so a zoom can keep that spot in place. */
function captureAnchor(s) {
    const { scroller } = ui;
    const middle = scroller.scrollTop + scroller.clientHeight / 2;
    const boxes = pageBoxes(s);
    let index = boxes.findIndex((box) => box.top + box.height >= middle);
    if (index === -1) {
        index = boxes.length - 1;
    }
    const box = boxes[index];

    return {
        index,
        y: box.height > 0 ? (middle - box.top) / box.height : 0,
        x: scroller.scrollWidth > 0 ? (scroller.scrollLeft + scroller.clientWidth / 2) / scroller.scrollWidth : 0.5,
    };
}

function restoreAnchor(s, anchor) {
    const { scroller } = ui;
    const box = pageBoxes(s)[anchor.index];
    if (box) {
        scroller.scrollTop = box.top + anchor.y * box.height - scroller.clientHeight / 2;
    }
    scroller.scrollLeft = anchor.x * scroller.scrollWidth - scroller.clientWidth / 2;
}

// ---------------------------------------------------------------- zoom and pages

/**
 * Show the pages at `scale`, keeping the spot in the middle of the viewer where it was.
 *
 * @param {object} s session
 * @param {number} scale
 * @param {{ fit?: boolean, anchor?: boolean, immediate?: boolean }} [options]
 */
function applyScale(s, scale, { fit = false, anchor = true, immediate = false } = {}) {
    const keep = anchor && s.ready ? captureAnchor(s) : null;
    s.scale = scale;
    s.fit = fit;
    s.renderer.setScale(scale, { immediate });
    if (keep) {
        restoreAnchor(s, keep);
    }
    updatePill(s);
}

function updatePill(s) {
    const { zoom, zoomIn, zoomOut, fit } = ui;
    zoom.textContent = formatZoom(s.scale);
    zoomIn.disabled = s.scale >= MAX_ZOOM - 0.001;
    zoomOut.disabled = s.scale <= MIN_ZOOM + 0.001;
    fit.setAttribute('aria-pressed', String(s.fit));
    updatePage(s);
}

function currentPage(s) {
    const { scroller } = ui;
    // Scrolled to the very end: the last page, even when it is too short to reach the probe line.
    if (scroller.scrollTop > 0 && scroller.scrollTop + scroller.clientHeight >= scroller.scrollHeight - 2) {
        return s.renderer.pageCount;
    }
    // The page that holds the line a third of the way down the viewer.
    const probe = scroller.scrollTop + scroller.clientHeight / 3;
    const boxes = pageBoxes(s);
    const index = boxes.findIndex((box) => box.top + box.height + 8 >= probe);

    return index === -1 ? boxes.length : index + 1;
}

function updatePage(s) {
    const count = s.renderer.pageCount;
    const page = Math.min(Math.max(currentPage(s), 1), count);
    if (page === s.page && count === s.pageCount && ui.page.textContent) {
        return;
    }
    s.page = page;
    s.pageCount = count;
    ui.page.textContent = `${page} / ${count}`;
    ui.pageMobile.textContent = `Page ${page} of ${count}`;
    ui.prev.disabled = page <= 1;
    ui.next.disabled = page >= count;
}

function goToPage(s, page) {
    const boxes = pageBoxes(s);
    const box = boxes[Math.min(Math.max(page, 1), boxes.length) - 1];
    if (!box) {
        return;
    }
    const padding = parseFloat(getComputedStyle(ui.scroller).paddingTop);
    ui.scroller.scrollTo({ top: Math.max(0, box.top - padding), behavior: reducedMotion() ? 'auto' : 'smooth' });
}

// ---------------------------------------------------------------- pinch (touch screens)

function distance(touches) {
    return Math.hypot(touches[0].clientX - touches[1].clientX, touches[0].clientY - touches[1].clientY);
}

function midpoint(touches) {
    return { x: (touches[0].clientX + touches[1].clientX) / 2, y: (touches[0].clientY + touches[1].clientY) / 2 };
}

function onTouchStart(event) {
    const s = session;
    if (!s?.ready || event.touches.length !== 2) {
        return;
    }
    event.preventDefault();
    const rect = ui.pages.getBoundingClientRect();
    const mid = midpoint(event.touches);
    s.pinch = { distance: distance(event.touches), scale: s.scale, next: s.scale, mid };
    ui.pages.style.transformOrigin = `${mid.x - rect.left}px ${mid.y - rect.top}px`;
}

function onTouchMove(event) {
    const s = session;
    if (!s?.pinch || event.touches.length !== 2) {
        return;
    }
    event.preventDefault();
    const fit = currentFit(s);
    s.pinch.next = clampPinch((s.pinch.scale * distance(event.touches)) / s.pinch.distance, fit);
    // A cheap preview while the fingers move; the real re-layout and redraw happen when they lift.
    ui.pages.style.transform = `scale(${s.pinch.next / s.pinch.scale})`;
}

function onTouchEnd(event) {
    const s = session;
    if (!s?.pinch || event.touches.length >= 2) {
        return;
    }
    const { scale, next, mid } = s.pinch;
    s.pinch = null;
    ui.pages.style.transform = '';
    ui.pages.style.transformOrigin = '';
    if (Math.abs(next - scale) < 0.001) {
        return;
    }

    // Keep the point between the fingers where it was.
    const { scroller } = ui;
    const origin = scroller.getBoundingClientRect();
    const pagesRect = ui.pages.getBoundingClientRect();
    const pointX = mid.x - pagesRect.left;
    const pointY = mid.y - pagesRect.top;
    const offsetLeft = pagesRect.left - origin.left + scroller.scrollLeft;
    const offsetTop = pagesRect.top - origin.top + scroller.scrollTop;
    const ratio = next / scale;
    const fit = currentFit(s);

    applyScale(s, next, { fit: Math.abs(next - fit) < 0.001, anchor: false, immediate: true });

    const after = ui.pages.getBoundingClientRect();
    const newOffsetLeft = after.left - origin.left + scroller.scrollLeft;
    scroller.scrollLeft = newOffsetLeft + pointX * ratio - (mid.x - origin.left);
    scroller.scrollTop = offsetTop + pointY * ratio - (mid.y - origin.top);
    updatePage(s);
}

// ---------------------------------------------------------------- open / close

function endSession(s) {
    s.controller.abort();
    clearInterval(s.meterTimer);
    cancelAnimationFrame(s.scrollFrame);
    // pdf.js destroy is async (it ends the worker); nothing waits for it.
    Promise.resolve(s.renderer?.destroy()).catch(() => {});
    s.renderer = null;
}

function resetDialog() {
    ui.pages.replaceChildren();
    ui.pages.style.transform = '';
    ui.scroller.scrollTo(0, 0);
    ui.downloads.forEach((link) => link.setAttribute('href', '#'));
    setState('idle');
}

/**
 * Close the popup. Focus goes back to the element that opened it, if it is still on the page.
 */
export function closePreview() {
    const s = session;
    if (!s || !ui) {
        return;
    }
    session = null;
    endSession(s);
    if (ui.dialog.open) {
        ui.dialog.close();
    }
    document.documentElement.classList.remove('pv-open');
    resetDialog();
    if (s.trigger?.isConnected) {
        s.trigger.focus({ preventScroll: true });
    }
}

function gone(s) {
    const detail = { uuid: s.uuid, name: s.name, trigger: s.trigger };
    closePreview();
    s.onGone?.(detail);
    document.dispatchEvent(new CustomEvent(GONE_EVENT, { detail }));
}

/** GET (the bytes) or HEAD (only "is it still there") the content URL; a 404 or 410 throws GoneError. */
async function requestContent(s, method) {
    const response = await fetch(s.contentUrl, {
        method,
        credentials: 'same-origin',
        cache: 'no-store',
        signal: s.controller.signal,
    });
    if (response.status === 404 || response.status === 410) {
        throw new GoneError();
    }
    if (!response.ok) {
        throw new Error(`Preview content answered ${response.status}`);
    }

    return response;
}

async function load(s) {
    if (s.kind !== 'pdf') {
        // No preview for this type: still find out whether the file is gone, so the row goes away as it would for a PDF.
        await requestContent(s, 'HEAD');
        throw new NoPreviewError();
    }

    // Library and bytes in parallel; a failed library load must not hide a 404.
    const library = loadPdfRenderer();
    library.catch(() => {});
    const data = await (await requestContent(s, 'GET')).arrayBuffer();
    const create = await library;
    if (s !== session) {
        return;
    }

    const renderer = await create({ data, container: ui.pages, scroller: ui.scroller, signal: s.controller.signal });
    if (s !== session) {
        Promise.resolve(renderer.destroy()).catch(() => {});

        return;
    }
    if (renderer.pageCount < 1) {
        renderer.destroy();
        throw new Error('The document has no pages');
    }

    s.renderer = renderer;
    ui.pages.querySelector('.pv-skeleton')?.remove();
    setState('ready');
    s.ready = true;
    applyScale(s, currentFit(s), { fit: true, anchor: false, immediate: true });
}

/**
 * Open the preview for one file.
 *
 * @param {object} file
 * @param {string} file.uuid
 * @param {string} file.name original file name
 * @param {string} file.mime stored MIME type: application/pdf previews; the DOCX type shows "not available yet"
 * @param {string} file.sizeLabel e.g. "2.4 MB"
 * @param {string} file.expiresAt ISO-8601
 * @param {string} file.contentUrl GET /files/{uuid}/content
 * @param {string} file.downloadUrl GET /files/{uuid}/download
 * @param {HTMLElement} [file.trigger] gets focus back on close
 * @param {number} [file.retentionSeconds] defaults to <body data-retention-seconds>
 * @param {(detail: {uuid: string, name: string, trigger?: HTMLElement}) => void} [file.onGone] after a 404
 */
export function openPreview(file) {
    if (!ui) {
        initPreview();
    }
    if (!ui) {
        return;
    }
    const previous = session;
    if (previous) {
        // Another file while one is open: replace it in place (the popup stays open, focus moves to Close as on a
        // fresh open). The latest trigger gets focus back when the popup finally closes, and is the one a 404's
        // gone event reports, since it belongs to the file on screen; a call without a trigger keeps the previous one.
        session = null;
        endSession(previous);
        file = { ...file, trigger: file.trigger ?? previous.trigger };
    }

    const s = {
        ...file,
        kind: kindOf(file.mime),
        controller: new AbortController(),
        renderer: null,
        ready: false,
        scale: 1,
        fit: true,
        page: 0,
        pageCount: 0,
        pinch: null,
        mobile: isMobile(),
    };
    session = s;

    resetDialog();
    renderHeader(s);
    s.meterTimer = setInterval(() => refreshMeter(s), METER_REFRESH_MS);

    document.documentElement.classList.add('pv-open');
    if (!ui.dialog.open) {
        ui.dialog.showModal();
    }
    ui.close.focus();
    setState('loading');
    if (s.kind === 'pdf') {
        showSkeleton();
    }

    load(s).catch((error) => {
        if (s !== session) {
            return;
        }
        if (error instanceof GoneError) {
            gone(s);

            return;
        }
        if (!(error instanceof NoPreviewError)) {
            console.warn('Preview failed:', error);
        }
        endSession(s);
        ui.pages.replaceChildren();
        setState('error');
    });
}

// ---------------------------------------------------------------- lifecycle

/** Keep Tab inside the popup (the native modal already makes the page behind inert; this wraps at the ends). */
function trapTab(event) {
    if (event.key !== 'Tab') {
        return;
    }
    const focusable = [...ui.dialog.querySelectorAll('a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])')]
        .filter((el) => el.offsetParent !== null || el === document.activeElement);
    if (focusable.length === 0) {
        return;
    }
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (event.shiftKey && (document.activeElement === first || !ui.dialog.contains(document.activeElement))) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
    }
}

function onResize() {
    const s = session;
    if (s?.kind === 'pdf' && !s.ready && ui.dialog.dataset.state === 'loading') {
        showSkeleton();
    }
    if (!s?.ready) {
        return;
    }
    const mobile = isMobile();
    if (mobile !== s.mobile) {
        // Crossing the phone breakpoint starts again at fit.
        s.mobile = mobile;
        s.fit = true;
    }
    if (s.fit) {
        applyScale(s, currentFit(s), { fit: true });
    } else {
        updatePage(s);
    }
}

/**
 * Bind the popup on this page. Safe to call again (it re-binds to the current <x-preview-dialog>), e.g. on turbo:load.
 *
 * @param {Document|HTMLElement} [root]
 */
export function initPreview(root = document) {
    const dialog = root.querySelector('#preview-dialog');
    if (ui?.dialog === dialog && dialog?.isConnected) {
        return;
    }
    teardownPreview();
    expose();
    if (!dialog) {
        return;
    }

    const listeners = new AbortController();
    const on = (target, type, handler, options = {}) =>
        target.addEventListener(type, handler, { ...options, signal: listeners.signal });

    ui = { ...query(dialog), listeners, resizeObserver: null };

    on(dialog, 'cancel', (event) => {
        // Escape: close through our own path so focus and state are restored the same way every time.
        event.preventDefault();
        closePreview();
    });
    // Closed some other way (e.g. a second Escape the browser does not let us cancel). The event arrives a task after
    // dialog.close(), so the one from our own closePreview() can land after the next open(): only a dialog that is
    // really closed ends the session.
    on(dialog, 'close', () => {
        if (session && !dialog.open) {
            closePreview();
        }
    });
    on(dialog, 'keydown', trapTab);
    on(dialog, 'click', (event) => {
        // A click on the scrim (the dialog box itself is padded to the edges, so only the backdrop hits <dialog>).
        if (event.target === dialog && !isMobile()) {
            closePreview();
        }
    });
    on(ui.close, 'click', () => closePreview());
    on(ui.zoomIn, 'click', () => {
        const next = session?.ready && zoomInStep(session.scale);
        if (next) {
            applyScale(session, next);
        }
    });
    on(ui.zoomOut, 'click', () => {
        const next = session?.ready && zoomOutStep(session.scale);
        if (next) {
            applyScale(session, next);
        }
    });
    on(ui.fit, 'click', () => {
        if (session?.ready && !session.fit) {
            applyScale(session, currentFit(session), { fit: true });
        }
    });
    on(ui.prev, 'click', () => session?.ready && goToPage(session, session.page - 1));
    on(ui.next, 'click', () => session?.ready && goToPage(session, session.page + 1));
    on(ui.scroller, 'scroll', () => {
        const s = session;
        if (!s?.ready || s.scrollFrame) {
            return;
        }
        s.scrollFrame = requestAnimationFrame(() => {
            s.scrollFrame = 0;
            if (s === session) {
                updatePage(s);
            }
        });
    }, { passive: true });
    on(ui.scroller, 'touchstart', onTouchStart, { passive: false });
    on(ui.scroller, 'touchmove', onTouchMove, { passive: false });
    on(ui.scroller, 'touchend', onTouchEnd);
    on(ui.scroller, 'touchcancel', onTouchEnd);
    // iOS Safari's own pinch gesture would zoom the whole page instead of the document.
    on(dialog, 'gesturestart', (event) => event.preventDefault(), { passive: false });

    let resizeFrame = 0;
    ui.resizeObserver = new ResizeObserver(() => {
        cancelAnimationFrame(resizeFrame);
        resizeFrame = requestAnimationFrame(onResize);
    });
    ui.resizeObserver.observe(ui.scroller);
    listeners.signal.addEventListener('abort', () => cancelAnimationFrame(resizeFrame));
}

/**
 * Close the popup and unbind everything: no listeners, observers, timers, workers or open dialog are left.
 * Call before Turbo caches or replaces the page.
 */
export function teardownPreview() {
    if (!ui) {
        return;
    }
    const s = session;
    if (s) {
        // No focus return here: the page is going away.
        s.trigger = null;
        closePreview();
    } else if (ui.dialog.open) {
        ui.dialog.close();
    }
    document.documentElement.classList.remove('pv-open');
    ui.listeners.abort();
    ui.resizeObserver?.disconnect();
    ui = null;
}

const api = {
    open: openPreview,
    close: closePreview,
    init: initPreview,
    teardown: teardownPreview,
    /** True while the popup is open. */
    get isOpen() {
        return session !== null;
    },
};

/** Put the API on window.Ephemera (app.js creates that object; this only adds `preview`). */
function expose() {
    window.Ephemera = window.Ephemera ?? {};
    window.Ephemera.preview = api;
}

expose();
