// Upload page: one AJAX request per file. Progress shows in the upload panel; a successful upload is
// prepended to "Recently uploaded" from the 201 JSON and bumps the shell's active-file count.
import $ from 'jquery';
import { initDeleteDialog } from './delete-file';
import '../css/upload.css';

const $upload = $('#upload');
const $dropZone = $('#drop-zone');
const $input = $('#file-input');

const url = $upload.data('url');
const destroyUrlTemplate = String($upload.data('destroy-url'));
const maxBytes = Number($upload.data('max-bytes'));
const recentLimit = Number($upload.data('recent-limit'));
const extensionsByMime = $upload.data('extensions');
const tooLargeMessage = `The file must not be larger than ${$upload.data('max-size')}.`;

const RING_CIRCUMFERENCE = 50.27;
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

const plural = (count, one, many) => `${count} ${count === 1 ? one : many}`;

/* ---------------------------------------------------------------- Formatting (mirrors the Blade view) */

/** Same as Laravel's Number::fileSize($bytes, maxPrecision: 1): "2.4 MB", "318 KB". */
function formatFileSize(bytes) {
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    let value = bytes;
    let unit = 0;
    for (; value / 1024 > 0.9 && unit < units.length - 1; unit++) {
        value /= 1024;
    }

    return `${Math.round(value * 10) / 10} ${units[unit]}`;
}

/** "10 Dec 2026, 14:02" in UTC, like `created_at->format('j M Y, H:i')`. */
function formatUploadedAt(iso) {
    const date = new Date(iso);
    const pad = (number) => String(number).padStart(2, '0');

    return `${date.getUTCDate()} ${MONTHS[date.getUTCMonth()]} ${date.getUTCFullYear()}, `
        + `${pad(date.getUTCHours())}:${pad(date.getUTCMinutes())}`;
}

function fileIcon(extension) {
    const ext = String(extension).toLowerCase();
    const label = ext.toUpperCase().slice(0, 4);

    // Same classes as <x-file-icon>.
    return $('<span class="eph-ficon" aria-hidden="true"></span>')
        .addClass(['pdf', 'docx'].includes(ext) ? `eph-ficon--${ext}` : '')
        .toggleClass('eph-ficon--long', label.length > 3)
        .text(label);
}

/* ---------------------------------------------------------------- Recently uploaded */

const $recentBody = $('[data-recent-body]');

/** Add a row built from the upload's 201 JSON at the top of "Recently uploaded", keeping at most `recentLimit`. */
function prependRecent(file) {
    const extension = extensionsByMime?.[file.mime_type] ?? file.original_name.split('.').pop();

    const $name = $('<th scope="row" class="up-row__name"></th>').append(
        $('<div class="up-row__file"></div>').append(
            fileIcon(extension),
            $('<span class="up-row__label"></span>').attr('title', file.original_name).text(file.original_name),
        ),
    );
    const $download = $('<a class="eph-iconbtn"><i class="bi bi-download" aria-hidden="true"></i></a>')
        .attr('href', file.download_url)
        .attr('aria-label', `Download ${file.original_name}`);
    // Same markup as <x-delete-file-button>.
    const $delete = $('<button type="button" class="eph-iconbtn eph-iconbtn--danger js-delete-file" aria-haspopup="dialog">'
        + '<i class="bi bi-trash3" aria-hidden="true"></i></button>')
        .attr('data-url', destroyUrlTemplate.replace('__uuid__', encodeURIComponent(file.uuid)))
        .attr('data-name', file.original_name)
        .attr('aria-label', `Delete ${file.original_name}`);

    const $row = $('<tr class="up-row is-new"></tr>').attr('data-uuid', file.uuid).append(
        $name,
        $('<td class="up-row__uploaded"></td>').append(
            $('<time></time>').attr('datetime', file.created_at).text(formatUploadedAt(file.created_at)),
        ),
        $('<td class="up-row__size"></td>').text(formatFileSize(file.size_bytes)),
        $('<td class="up-row__meter"></td>').append(window.Ephemera.buildLifespanMeter(file.expires_at)),
        $('<td class="up-row__actions"></td>').append($download, $delete),
    );

    $recentBody.prepend($row);
    // A row being deleted (fading out) is already on its way out: don't count it, or one row too many goes.
    $recentBody.children('tr:not(.is-removing)').slice(recentLimit).remove();

    toggleRecentEmpty(false);
}

function toggleRecentEmpty(empty) {
    $('[data-recent-table], [data-recent-more]').prop('hidden', empty);
    $('[data-recent-empty]').prop('hidden', !empty);
}

// Delete from "Recently uploaded" through the same dialog as My files.
initDeleteDialog({ onEmpty: () => toggleRecentEmpty(true) });

/* ---------------------------------------------------------------- Upload panel */

const $panel = $('#upload-panel');
const $panelList = $('[data-panel-list]');
const $panelTitle = $('[data-panel-title]');
const $panelSummary = $('[data-panel-summary]');
const $panelBar = $('[data-panel-bar]');
const $panelFoot = $('[data-panel-foot]');
const $toggle = $('[data-panel-toggle]');

/** @type {{ $row: JQuery, state: 'uploading'|'done'|'error', progress: number }[]} */
let uploads = [];

// Phones start with the card collapsed to its summary (desktop ignores the class).
$panel.addClass('is-collapsed');

// Below 768px snackbars stack above the card instead of covering it (upload.css reads the card's height).
new ResizeObserver(([entry]) => {
    document.documentElement.style.setProperty('--eph-upload-card-h', `${Math.ceil(entry.borderBoxSize[0].blockSize)}px`);
}).observe($panel[0]);

function isCollapsed() {
    return $panel.hasClass('is-collapsed');
}

function renderPanel() {
    const total = uploads.length;
    const done = uploads.filter((upload) => upload.state === 'done').length;
    const failed = uploads.filter((upload) => upload.state === 'error').length;
    const pending = total - done - failed;

    let title;
    if (pending > 0) {
        title = `Uploading ${done} of ${total}`;
    } else if (done === 0) {
        title = `${plural(failed, 'upload', 'uploads')} failed`;
    } else if (failed > 0) {
        title = `${done} uploaded, ${failed} failed`;
    } else {
        title = `${plural(done, 'upload', 'uploads')} complete`;
    }
    if ($panelTitle.text() !== title) {
        $panelTitle.text(title);
    }

    const action = isCollapsed() ? 'Show' : 'Hide';
    // Once finished, the title already counts the failures.
    $panelSummary.text(failed > 0 && pending > 0 ? `${failed} failed · ${action}` : action);

    const overall = total === 0 ? 0 : uploads.reduce((sum, upload) => sum + upload.progress, 0) / total;
    $panelBar.css('width', `${Math.round(overall)}%`);

    $panelFoot.prop('hidden', pending > 0 || done === 0);
}

function setCollapsed(collapsed) {
    $panel.toggleClass('is-collapsed', collapsed);
    $toggle.attr('aria-expanded', String(!collapsed)).attr('aria-label', collapsed ? 'Show uploads' : 'Hide uploads');
    renderPanel();
}

function showPanel() {
    $panel.prop('hidden', false);
    $upload.addClass('has-panel');
}

/** Hide the panel and forget finished uploads; ones still running keep going and come back with the next file. */
function closePanel() {
    $panel.prop('hidden', true);
    $upload.removeClass('has-panel');

    uploads = uploads.filter((upload) => {
        if (upload.state !== 'uploading') {
            upload.$row.remove();
        }

        return upload.state === 'uploading';
    });
    renderPanel();
}

$('[data-panel-close]').on('click', closePanel);
$toggle.on('click', (event) => {
    event.stopPropagation();
    setCollapsed(!isCollapsed());
});
// On phones the whole header toggles the card, as in the mockup.
$('[data-panel-head]').on('click', (event) => {
    if ($toggle.is(':visible') && !$(event.target).closest('button').length) {
        setCollapsed(!isCollapsed());
    }
});

function addPanelRow(file) {
    const $row = $($('#upload-row').prop('content').firstElementChild.cloneNode(true));
    $row.find('.eph-ficon').replaceWith(fileIcon(file.name.includes('.') ? file.name.split('.').pop() : ''));
    $row.find('.up-item__name').text(file.name).attr('title', file.name);
    $row.find('.up-ring').attr('aria-label', `Uploading ${file.name}`);
    $panelList.append($row);

    const upload = { $row, state: 'uploading', progress: 0 };
    uploads.push(upload);
    showPanel();
    renderPanel();

    return upload;
}

function setProgress(upload, percent) {
    upload.progress = percent;
    upload.$row.find('.up-ring').attr('aria-valuenow', percent);
    upload.$row.find('.up-ring__fill').css('stroke-dashoffset', RING_CIRCUMFERENCE * (1 - percent / 100));
    renderPanel();
}

function finishUpload(upload, succeeded, message = '') {
    upload.state = succeeded ? 'done' : 'error';
    upload.progress = 100;

    const $state = succeeded
        ? $('<i class="bi bi-check-circle up-item__ok" role="img" aria-label="Uploaded"></i>')
        : $('<i class="bi bi-exclamation-circle up-item__err" role="img" aria-label="Failed"></i>');
    upload.$row.find('.up-item__state').empty().append($state);

    if (!succeeded) {
        upload.$row.addClass('is-error').find('.up-item__msg').text(message).prop('hidden', false);
    }

    // Closed while this one was still running: report the result as a snackbar instead.
    if ($panel.prop('hidden')) {
        const name = upload.$row.find('.up-item__name').text();
        if (succeeded) {
            window.showToast(`“${name}” uploaded`, 'success', { name });
        } else {
            window.showToast(`“${name}” was not uploaded.`, 'danger', { name, detail: message });
        }
        uploads = uploads.filter((item) => item !== upload);
        upload.$row.remove();
    }

    renderPanel();
}

/* ---------------------------------------------------------------- Uploading */

function errorMessage(xhr) {
    // nginx rejects very large requests itself, with an HTML page instead of JSON.
    if (xhr.status === 413) {
        return tooLargeMessage;
    }
    if (xhr.status === 419) {
        return 'Your session has expired. Reload the page and try again.';
    }
    if (xhr.status === 422) {
        return xhr.responseJSON?.errors?.file?.[0] ?? xhr.responseJSON?.message ?? 'The file was rejected.';
    }
    if (xhr.status === 0) {
        return 'Network error. Check your connection and try again.';
    }

    return 'Upload failed. Please try again.';
}

function uploadFile(file) {
    const upload = addPanelRow(file);

    // Checked again by the server; this only avoids sending a file that cannot be accepted.
    // The type is detected from the content, so only the server can check it.
    if (file.size > maxBytes) {
        finishUpload(upload, false, tooLargeMessage);

        return;
    }

    const data = new FormData();
    data.append('file', file);

    $.ajax({
        url,
        method: 'POST',
        data,
        processData: false,
        contentType: false,
        xhr() {
            const xhr = $.ajaxSettings.xhr();
            xhr.upload.addEventListener('progress', (event) => {
                if (event.lengthComputable) {
                    setProgress(upload, Math.round((event.loaded / event.total) * 100));
                }
            });

            return xhr;
        },
    })
        .done((response) => {
            finishUpload(upload, true);
            prependRecent(response.data);
            window.Ephemera.adjustActiveFileCount(1);
        })
        .fail((xhr) => finishUpload(upload, false, errorMessage(xhr)));
}

function uploadFiles(files) {
    Array.from(files).forEach(uploadFile);
}

$input.on('change', () => {
    uploadFiles($input[0].files);
    // Allow choosing the same file again.
    $input.val('');
});

// On this page the shell's Upload button opens the file picker instead of reloading the page.
$('[data-shell-upload]').on('click', (event) => {
    event.preventDefault();
    $input.trigger('click');
});

/* ---------------------------------------------------------------- Drag and drop */

const carriesFiles = (event) => Array.from(event.originalEvent.dataTransfer?.types ?? []).includes('Files');

// A file dropped next to the drop zone must not make the browser open it and leave the page.
$(document).on('dragover drop', (event) => {
    if (carriesFiles(event)) {
        event.preventDefault();
    }
});

$dropZone
    .on('dragenter dragover', (event) => {
        if (!carriesFiles(event)) {
            return;
        }
        event.preventDefault();
        event.originalEvent.dataTransfer.dropEffect = 'copy';

        const count = Array.from(event.originalEvent.dataTransfer.items ?? []).filter((item) => item.kind === 'file').length;
        $('[data-drag-count]').text(count > 0 ? plural(count, 'file', 'files') : '');
        $dropZone.addClass('is-over');
    })
    .on('dragleave', (event) => {
        // Moving onto a child element also fires dragleave.
        if (!$dropZone[0].contains(event.originalEvent.relatedTarget)) {
            $dropZone.removeClass('is-over');
        }
    })
    .on('drop', (event) => {
        event.preventDefault();
        $dropZone.removeClass('is-over');
        uploadFiles(event.originalEvent.dataTransfer.files);
    });
