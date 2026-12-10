// Opening the preview popup (resources/js/preview) from file rows: My files and Upload's "Recently uploaded".
//
// Each row's file name is a `.js-preview-file` button stretched over the whole row (app.css), so a click anywhere on
// the row, or Tab + Enter on the name, opens the preview. Download and Delete sit above it and keep their own action.
// The button carries what the popup shows: data-name, -mime, -size, -expires-at, -content-url, -download-url; the row
// carries data-uuid.
import $ from 'jquery';
import { GONE_EVENT, initPreview, openPreview, teardownPreview } from './preview';

const ROW = '#content tr[data-uuid]';

let instances = 0;

/** The row of a file on the current page, if it is there and not already on its way out. */
function liveRow(uuid) {
    const row = document.querySelector(`#content tr[data-uuid="${CSS.escape(uuid)}"]`);

    return row && !row.classList.contains('is-removing') ? row : null;
}

function open(button) {
    const row = button.closest(ROW);
    if (!row || row.classList.contains('is-removing')) {
        return;
    }

    openPreview({
        uuid: row.dataset.uuid,
        name: button.dataset.name,
        mime: button.dataset.mime,
        sizeLabel: button.dataset.size,
        expiresAt: button.dataset.expiresAt,
        contentUrl: button.dataset.contentUrl,
        downloadUrl: button.dataset.downloadUrl,
        trigger: button,
    });
}

/**
 * Bind the preview popup and the file rows on this page (call from the page's init on every Turbo render).
 *
 * When the preview finds the file gone (expired or deleted meanwhile; the popup has already closed), the snackbar
 * "“name” is no longer available" shows and, if the row is still on the page, `onGone($row)` removes it like a delete.
 *
 * @param {object} options
 * @param {($row: JQuery) => void} options.onGone
 * @returns {() => void} teardown: unbinds everything and closes the popup (run before Turbo renders the next page)
 */
export function initFilePreview({ onGone }) {
    const ns = `.ephPreview${++instances}`;

    initPreview();

    $(document).on(`click${ns}`, '#content .js-preview-file', function () {
        open(this);
    });

    // The stretched name covers the row, so this only catches clicks that reach the row some other way (a browser
    // that does not position table rows): anywhere but a link or button opens the preview too.
    $(document).on(`click${ns}`, ROW, function (event) {
        if ($(event.target).closest('a, button').length) {
            return;
        }
        const button = this.querySelector('.js-preview-file');
        if (button) {
            open(button);
        }
    });

    const gone = ({ detail: { uuid, name } }) => {
        window.showToast(`“${name}” is no longer available`, 'warning', { name, icon: 'bi-clock-history eph-snack__icon--fuse' });

        const row = liveRow(uuid);
        if (row) {
            onGone($(row));
        }
    };
    document.addEventListener(GONE_EVENT, gone);

    return () => {
        $(document).off(ns);
        document.removeEventListener(GONE_EVENT, gone);
        teardownPreview();
    };
}

/** True while the preview popup is open (a page refresh would close it). */
export function isPreviewOpen() {
    return Boolean(window.Ephemera?.preview?.isOpen);
}
