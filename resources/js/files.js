// My files page: the shared delete flow, plus this page's file count, pager and reload of an emptied page.
import * as Turbo from '@hotwired/turbo';
import $ from 'jquery';
import { initDeleteDialog } from './delete-file';
import '../css/files.css';

// Long enough to read the snackbar before the emptied page is reloaded.
const RELOAD_DELAY_MS = 1500;

/** Keep "23 files" and the pager's "1–20 of 23" in step with the rows on screen. */
function decrementTotals() {
    const $count = $('[data-files-total]');
    const total = Math.max(0, Number($count.attr('data-files-total')) - 1);
    $count.attr('data-files-total', total).find('[data-files-count-label]').text(`${total} ${total === 1 ? 'file' : 'files'}`);

    const $range = $('.eph-pager__range');
    const match = $range.text().trim().match(/^(\d+)–(\d+) of (\d+)$/);
    if (match) {
        const [, first, last, of] = match.map(Number);
        $range.text(`${first}–${Math.max(first, last - 1)} of ${Math.max(0, of - 1)}`);
    }
}

/**
 * Set up My files after Turbo rendered it (resources/js/app.js). Returns the teardown run before the next render.
 *
 * @returns {() => (Promise<void>|undefined)} see initDeleteDialog()'s destroy
 */
export function initFilesPage() {
    let reloadTimer = null;

    const destroyDeleteDialog = initDeleteDialog({
        onDeleted: decrementTotals,
        // The server redirects a page past the end to the last page, so an emptied page 2 lands on page 1.
        onEmpty: () => {
            reloadTimer = setTimeout(() => Turbo.visit(window.location.href, { action: 'replace' }), RELOAD_DELAY_MS);
        },
    });

    return () => {
        clearTimeout(reloadTimer);

        return destroyDeleteDialog();
    };
}
