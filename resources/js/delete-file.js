// Shared delete flow for `.js-delete-file` buttons in table rows (My files, Upload's "Recently uploaded"):
// confirm dialog (<x-delete-dialog>), AJAX delete, snackbar, nav count, and the row fading out.
import { Modal } from 'bootstrap';
import $ from 'jquery';
import '../css/delete-dialog.css';

const FADE_MS = 150;
const COLLAPSE_MS = 200;

const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

/** "“name” will be deleted now instead of in 7 m. This can't be undone." */
function confirmText($row, name) {
    const meter = $row.find('[data-lifespan-meter]').get(0);
    const state = meter
        ? window.Ephemera.meterState(meter.dataset.expiresAt, Number(meter.dataset.retentionSeconds))
        : null;

    if (state && state.secondsLeft <= 0) {
        return `“${name}” has expired and is about to be deleted. Delete it now? This can't be undone.`;
    }

    const when = state ? ` instead of in ${state.label}` : '';

    return `“${name}” will be deleted now${when}. This can't be undone.`;
}

/** True while `element` is attached to the page inside `container`. */
function isShownIn(element, container) {
    return Boolean(element && container && element.isConnected && container.contains(element));
}

/** Move focus somewhere sensible before the row (and the focused element in it) disappears. */
function focusAfterRemoval($row) {
    const $next = $row.nextAll('tr:not(.is-removing)').first().length
        ? $row.nextAll('tr:not(.is-removing)').first()
        : $row.prevAll('tr:not(.is-removing)').first();

    if ($next.length) {
        $next.find('.js-delete-file').trigger('focus');
    } else {
        $('#content').trigger('focus');
    }
}

/**
 * The dialog's row left the page while the dialog was open (an upload pushed it out of "Recently uploaded"):
 * focus the first row still in that list, or the page content when none is left.
 */
function focusListOrContent(list) {
    const $first = isShownIn(list, document.body) ? $(list).children('tr:not(.is-removing)').first() : $();

    if ($first.length) {
        $first.find('.js-delete-file').trigger('focus');
    } else {
        $('#content').trigger('focus');
    }
}

// Longer than Bootstrap's modal transition (300ms).
const MODAL_SETTLE_MS = 500;

/** True while the dialog is shown or still fading in or out. */
export function isDialogUp(dialogEl) {
    return dialogEl.classList.contains('show') || dialogEl.style.display === 'block';
}

/** Close a shown dialog at once (no animation) and undo what Bootstrap did to the page for it. */
function closeNow(dialogEl) {
    const modal = Modal.getInstance(dialogEl);
    if (modal && isDialogUp(dialogEl)) {
        // Bootstrap ends a running show/hide transition from a timer, which fails on a disposed instance.
        setTimeout(() => modal.dispose(), MODAL_SETTLE_MS);
    } else {
        modal?.dispose();
    }
    document.querySelectorAll('.modal-backdrop').forEach((backdrop) => backdrop.remove());
    document.body.classList.remove('modal-open');
    document.body.style.removeProperty('overflow');
    document.body.style.removeProperty('padding-right');
    dialogEl.classList.remove('show');
    dialogEl.style.removeProperty('display');
    dialogEl.removeAttribute('aria-modal');
    dialogEl.removeAttribute('role');
    dialogEl.setAttribute('aria-hidden', 'true');
}

let instances = 0;

/**
 * Wire up the delete dialog on this page.
 *
 * Returns `destroy()`, called before Turbo renders another page (resources/js/app.js): it removes every handler and
 * observer added here and closes a dialog that is still open, so nothing is left behind or bound twice.
 *
 * @param {object} [hooks]
 * @param {() => void} [hooks.onDeleted] after the server confirmed (or the file was already gone); update page counts here
 * @param {() => void} [hooks.onEmpty] once the last row of a table body still on the page has been removed
 * @returns {() => void} destroy
 */
export function initDeleteDialog({ onDeleted = () => {}, onEmpty = () => {} } = {}) {
    const dialogEl = document.getElementById('delete-dialog');

    if (!dialogEl) {
        return () => {};
    }

    const ns = `.ephDelete${++instances}`;
    const listeners = new AbortController();
    const { signal } = listeners;
    // Set by destroy(): a DELETE still running then only reports its result, the page it was on is gone.
    let destroyed = false;

    // The row the dialog is about, its delete button, and how the dialog was closed.
    let pending = null;
    // True while the DELETE request runs: the dialog cannot be dismissed then.
    let busy = false;

    // Below 768px snackbars stack above the open bottom sheet instead of covering its buttons (delete-dialog.css).
    const sheetObserver = new ResizeObserver(([entry]) => {
        document.documentElement.style.setProperty('--eph-sheet-h', `${Math.ceil(entry.borderBoxSize[0].blockSize)}px`);
    });
    sheetObserver.observe(dialogEl.querySelector('.modal-content'));

    /**
     * Fade the row, collapse it, then drop it.
     *
     * `list` is the table body the row was in when its dialog opened. The page may change the list while the dialog
     * is open (Upload's "Recently uploaded" drops its oldest row when an upload finishes), so:
     * - a row that is no longer in that list is already off screen: there is nothing to animate, focus goes to the
     *   list's first row (or the page content), and it says nothing about whether the list is empty;
     * - "is the list empty" is read from the live list once the row is gone, never from the removed row.
     */
    function removeRow($row, list) {
        if ($row.hasClass('is-removing')) {
            return;
        }

        if (!isShownIn($row[0], list)) {
            $row.remove();
            focusListOrContent(list);

            return;
        }

        focusAfterRemoval($row);

        const finish = () => {
            $row.remove();

            if (!destroyed && isShownIn(list, document.body) && $(list).children('tr').length === 0) {
                onEmpty();
            }
        };

        $row.addClass('is-removing');

        if (reducedMotion.matches) {
            finish();

            return;
        }

        setTimeout(() => {
            const $cells = $row.children('th, td');
            $cells.wrapInner('<div class="eph-collapse"></div>');
            $cells.css('border-bottom-color', 'transparent');
            $row.css('border-bottom-color', 'transparent');
            $cells.animate({ paddingTop: 0, paddingBottom: 0, height: 0 }, COLLAPSE_MS);
            // Rows laid out as grids (narrow "Recently uploaded") have a min-height of their own.
            $row.animate({ minHeight: 0 }, COLLAPSE_MS);
            $cells.children('.eph-collapse').slideUp(COLLAPSE_MS);
            $.when($row.promise(), $cells.promise(), $cells.children('.eph-collapse').promise()).done(finish);
        }, FADE_MS);
    }

    function setBusy(value) {
        busy = value;
        $(dialogEl).find('button').prop('disabled', value);
        $(dialogEl).find('.modal-content').attr('aria-busy', value ? 'true' : null);
    }

    function closeDialog(request, outcome) {
        request.outcome = outcome;
        setBusy(false);
        Modal.getOrCreateInstance(dialogEl).hide();
    }

    function deleted() {
        window.Ephemera.adjustActiveFileCount(-1);
        onDeleted();
    }

    $(document).on(`click${ns}`, '.js-delete-file', function () {
        const $button = $(this);
        const $row = $button.closest('tr');
        const name = $button.attr('data-name');

        pending = { $button, $row, list: $row.parent()[0], name, url: $button.attr('data-url'), outcome: 'cancelled' };

        $('#delete-dialog-text').text(confirmText($row, name));
        setBusy(false);
        Modal.getOrCreateInstance(dialogEl).show($button[0]);
    });

    // Escape / backdrop clicks do nothing while the request runs.
    dialogEl.addEventListener('hide.bs.modal', (event) => {
        if (busy) {
            event.preventDefault();
        }
    }, { signal });

    // Start on the safe choice.
    dialogEl.addEventListener('shown.bs.modal', () => {
        dialogEl.querySelector('.eph-confirm__cancel').focus();
    }, { signal });

    // Bootstrap's focus trap only reacts to focus landing elsewhere on the page; with nothing focusable after the
    // dialog, Tab would leave for the browser chrome. Wrap between the two buttons instead.
    dialogEl.addEventListener('keydown', (event) => {
        if (event.key !== 'Tab') {
            return;
        }

        const buttons = [...dialogEl.querySelectorAll('.eph-confirm__actions button:not(:disabled)')];
        const first = buttons[0];
        const last = buttons[buttons.length - 1];

        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    }, { signal });

    // Bootstrap does not return focus for dialogs opened from script.
    dialogEl.addEventListener('hidden.bs.modal', () => {
        if (!pending) {
            return;
        }

        const { $button, $row, list, outcome } = pending;
        pending = null;

        if (outcome === 'removed') {
            removeRow($row, list);
        } else if ($button.closest('body').length) {
            $button.prop('disabled', false).trigger('focus');
        } else {
            focusListOrContent(list);
        }
    }, { signal });

    $(document).on(`click${ns}`, '[data-confirm-delete]', () => {
        if (!pending || busy) {
            return;
        }

        const request = pending;
        const { name, url } = request;
        setBusy(true);
        request.$button.prop('disabled', true);

        $.ajax({ url, method: 'DELETE' })
            .done(() => {
                if (destroyed) {
                    window.showToast(`“${name}” deleted`, 'success', { name });

                    return;
                }
                deleted();
                window.showToast(`“${name}” deleted`, 'success', { name });
                closeDialog(request, 'removed');
            })
            .fail((xhr) => {
                if (destroyed) {
                    window.showToast(xhr.status === 404 ? `“${name}” no longer exists.` : `Could not delete “${name}”.`,
                        xhr.status === 404 ? 'warning' : 'danger', { name });

                    return;
                }

                // Already deleted or expired: the row is stale, so drop it too.
                if (xhr.status === 404) {
                    deleted();
                    window.showToast(`“${name}” no longer exists.`, 'warning', { name });
                    closeDialog(request, 'removed');

                    return;
                }

                // 419: the CSRF token expired while the page was open.
                if (xhr.status === 419) {
                    window.showToast('Your session has expired. Reload the page and try again.', 'danger');
                } else {
                    window.showToast(`Could not delete “${name}”.`, 'danger', { name, detail: 'Please try again.' });
                }
                closeDialog(request, 'failed');
            });
    });

    return function destroy() {
        destroyed = true;
        $(document).off(ns);
        listeners.abort();
        sheetObserver.disconnect();
        document.documentElement.style.removeProperty('--eph-sheet-h');
        pending = null;
        busy = false;
        closeNow(dialogEl);
    };
}
