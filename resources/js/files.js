// File list page behaviour (piece P2).
import $ from 'jquery';

// Long enough to read the toast before the emptied page is reloaded.
const RELOAD_DELAY_MS = 1500;

function removeRow($row) {
    $row.fadeOut(400, () => {
        $row.remove();

        if ($('#files-table-body tr').length === 0) {
            setTimeout(() => window.location.reload(), RELOAD_DELAY_MS);
        }
    });
}

$(document).on('click', '.js-delete-file', function () {
    const $button = $(this);
    const name = $button.attr('data-name');

    if (!window.confirm(`Delete "${name}"? This cannot be undone.`)) {
        return;
    }

    const $row = $button.closest('tr');
    $button.prop('disabled', true);

    $.ajax({ url: $button.attr('data-url'), method: 'DELETE' })
        .done(() => {
            window.showToast(`"${name}" was deleted.`, 'success');
            removeRow($row);
        })
        .fail((xhr) => {
            // Already deleted or expired: the row is stale, so drop it too.
            if (xhr.status === 404) {
                window.showToast(`"${name}" no longer exists.`, 'warning');
                removeRow($row);

                return;
            }

            $button.prop('disabled', false);

            // 419: the CSRF token expired while the page was open.
            window.showToast(
                xhr.status === 419
                    ? 'Your session has expired. Reload the page and try again.'
                    : `Could not delete "${name}". Please try again.`,
                'danger',
            );
        });
});
