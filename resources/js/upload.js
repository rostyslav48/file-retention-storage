// Upload page: one AJAX request per file. Progress shows in the upload panel; a successful upload is
// prepended to "Recently uploaded" from the 201 JSON and bumps the shell's active-file count.
//
// With Turbo Drive the panel lives in the layout (`data-turbo-permanent`), so it and the requests behind it outlive
// the page: an upload keeps going when the user switches to My files, and the page shown when it finishes is updated
// (see onUploaded). initUploadPanel() runs once; initUploadPage() runs on every visit to Upload (resources/js/app.js).
import * as Turbo from '@hotwired/turbo';
import $ from 'jquery';
import { initDeleteDialog, isDialogUp, removeFileRow } from './delete-file';
import { initFilePreview, isPreviewOpen } from './file-preview';
import '../css/upload.css';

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

/** The file name that opens the preview, from the upload's 201 JSON. Same markup as <x-preview-file-button>. */
function previewButton(file) {
    return $('<button type="button" class="up-row__label eph-rowbtn js-preview-file" aria-haspopup="dialog"></button>')
        .attr({
            title: file.original_name,
            'data-name': file.original_name,
            'data-mime': file.mime_type,
            'data-size': formatFileSize(file.size_bytes),
            'data-expires-at': file.expires_at,
            'data-content-url': file.content_url,
            'data-download-url': file.download_url,
        })
        .text(file.original_name);
}

/** Add a row built from the upload's 201 JSON at the top of "Recently uploaded", keeping at most `recentLimit`. */
function prependRecent($upload, $recentBody, file) {
    const destroyUrlTemplate = String($upload.data('destroy-url'));
    const recentLimit = Number($upload.data('recent-limit'));
    const extension = $upload.data('extensions')?.[file.mime_type] ?? file.original_name.split('.').pop();

    const $name = $('<th scope="row" class="up-row__name"></th>').append(
        $('<div class="up-row__file"></div>').append(
            fileIcon(extension),
            previewButton(file),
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

/* ---------------------------------------------------------------- Upload panel (permanent, set up once) */

// Set by initUploadPanel(); the elements are `data-turbo-permanent`, so they stay the same across visits.
let $panel = $();
let $panelList = $();
let $panelTitle = $();
let $panelSummary = $();
let $panelBar = $();
let $panelFoot = $();
let $toggle = $();

/** @type {{ $row: JQuery, state: 'uploading'|'done'|'error', progress: number }[]} */
let uploads = [];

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
}

/** Hide the panel and forget finished uploads; ones still running keep going and come back with the next file. */
function closePanel() {
    $panel.prop('hidden', true);

    uploads = uploads.filter((upload) => {
        if (upload.state !== 'uploading') {
            upload.$row.remove();
        }

        return upload.state === 'uploading';
    });
    renderPanel();
}

/** Bind the panel once, on the first page load. Its elements are permanent, so the handlers stay with them. */
export function initUploadPanel() {
    $panel = $('#upload-panel');
    if (!$panel.length) {
        return;
    }
    $panelList = $panel.find('[data-panel-list]');
    $panelTitle = $panel.find('[data-panel-title]');
    $panelSummary = $panel.find('[data-panel-summary]');
    $panelBar = $panel.find('[data-panel-bar]');
    $panelFoot = $panel.find('[data-panel-foot]');
    $toggle = $panel.find('[data-panel-toggle]');

    // Phones start with the card collapsed to its summary (desktop ignores the class).
    $panel.addClass('is-collapsed');

    // Below 768px snackbars and the floating Upload button stay above the card (upload.css reads its height).
    new ResizeObserver(([entry]) => {
        document.documentElement.style.setProperty('--eph-upload-card-h', `${Math.ceil(entry.borderBoxSize[0].blockSize)}px`);
    }).observe($panel[0]);

    $panel.find('[data-panel-close]').on('click', closePanel);
    $toggle.on('click', (event) => {
        event.stopPropagation();
        setCollapsed(!isCollapsed());
    });
    // On phones the whole header toggles the card, as in the mockup.
    $panel.find('[data-panel-head]').on('click', (event) => {
        if ($toggle.is(':visible') && !$(event.target).closest('button').length) {
            setCollapsed(!isCollapsed());
        }
    });

    document.addEventListener('turbo:visit', () => {
        visiting = true;
    });
    // Registered before app.js's own listener (which tears the page down), so focus is read as the user left it.
    document.addEventListener('turbo:before-render', () => {
        if (refreshing) {
            focusBeforeRefresh = focusedRowControl();
        }
    });
    document.addEventListener('turbo:load', () => {
        visiting = false;
        afterRefresh();
        if (refreshAfterVisit) {
            refreshAfterVisit = false;
            scheduleRefresh();
        }
    });
}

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

/* ---------------------------------------------------------------- Showing a finished upload on the current page */

// True from the start of a Turbo visit until the new page has loaded.
let visiting = false;
// An upload finished while a visit was under way: the page being fetched may have been rendered without it.
let refreshAfterVisit = false;
let refreshTimer = null;
// Files stored since the last refresh started, and those the running refresh is meant to show: only these rows
// play the entrance (rows that merely moved, e.g. onto page 2, do not).
let uploadedSinceRefresh = new Set();
let uploadedInRefresh = null;
// True from the start of an in-place refresh until its page has loaded.
let refreshing = false;
// The row control that had focus just before the refreshed page was rendered (by file uuid), so focus stays on that
// file's control. Read at `turbo:before-render`, not when the refresh starts: focus may move while the page is fetched.
let focusBeforeRefresh = null;

const REFRESH_DEBOUNCE_MS = 300;
const REFRESH_RETRY_MS = 500;
const ROW_CONTROLS = 'a[href], button, input, select, textarea, [tabindex]';

const rowByUuid = (uuid) => document.querySelector(`#content [data-uuid="${CSS.escape(uuid)}"]`);

/**
 * Nothing on the page is in the middle of something a refresh would cut short (a dialog, the preview, a row going
 * away). A refresh renders the page again, and every render first closes the page's dialogs (resources/js/app.js).
 */
const pageIsIdle = () => !visiting
    && !isPreviewOpen()
    && !$('.modal').filter((_, dialog) => isDialogUp(dialog)).length
    && !$('#content .is-removing').length;

/** The focused control inside a file row, as the row's uuid and the control's position in that row. */
function focusedRowControl() {
    const element = document.activeElement;
    const row = element?.closest('#content [data-uuid]');
    if (!row) {
        return null;
    }

    return { element, uuid: row.getAttribute('data-uuid'), index: [...row.querySelectorAll(ROW_CONTROLS)].indexOf(element) };
}

/**
 * Reload the current page from the server in place (Turbo morph: scroll stays), once it is idle.
 * Several uploads finishing together cause one refresh.
 */
function scheduleRefresh(delay = REFRESH_DEBOUNCE_MS) {
    clearTimeout(refreshTimer);
    refreshTimer = setTimeout(() => {
        if (!pageIsIdle()) {
            scheduleRefresh(REFRESH_RETRY_MS);

            return;
        }
        uploadedInRefresh = uploadedSinceRefresh;
        uploadedSinceRefresh = new Set();
        refreshing = true;
        Turbo.visit(window.location.href, { action: 'replace', refresh: { method: 'morph', scroll: 'preserve' } });
    }, delay);
}

/**
 * After a refresh: let the uploaded rows it brought play their entrance (see app.css), and put focus back on the
 * same file's control. The morph matches rows by position, so the focused element may now belong to another file.
 */
function afterRefresh() {
    const uploaded = uploadedInRefresh;
    const focus = focusBeforeRefresh;
    uploadedInRefresh = null;
    focusBeforeRefresh = null;
    refreshing = false;

    uploaded?.forEach((uuid) => rowByUuid(uuid)?.classList.add('is-new'));

    // Leave focus alone if something else took it while the page was rendered.
    if (!focus || (document.activeElement !== focus.element && document.activeElement !== document.body)) {
        return;
    }
    const row = rowByUuid(focus.uuid);
    const control = row && (focus.index < 0 ? row : row.querySelectorAll(ROW_CONTROLS)[focus.index]);
    if (control) {
        control.focus();
    } else if (document.activeElement === focus.element) {
        // That file is no longer on this page: do not stay on whichever file took its place.
        document.getElementById('content')?.focus();
    }
}

/**
 * A file was stored (201). On Upload its row goes to the top of "Recently uploaded" at once, as before. Any other
 * page (My files) is refreshed from the server, which brings the new row, the totals, the pager and the nav count.
 */
function onUploaded(file) {
    uploadedSinceRefresh.add(file.uuid);

    if (visiting) {
        refreshAfterVisit = true;

        return;
    }

    const $upload = $('#upload');
    const $recentBody = $upload.find('[data-recent-body]');
    if (!$recentBody.length) {
        scheduleRefresh();

        return;
    }
    // Shown right here, no refresh needed.
    uploadedSinceRefresh.delete(file.uuid);

    // Rendered by the server already (the page loaded after the file was stored): it is in the count too.
    if ($recentBody.children().filter((_, row) => row.getAttribute('data-uuid') === file.uuid).length) {
        return;
    }
    prependRecent($upload, $recentBody, file);
    window.Ephemera.adjustActiveFileCount(1);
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

function uploadFile(file, { url, maxBytes, tooLargeMessage }) {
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
            onUploaded(response.data);
        })
        .fail((xhr) => finishUpload(upload, false, errorMessage(xhr)));
}

/* ---------------------------------------------------------------- Upload page (every visit) */

const carriesFiles = (event) => Array.from(event.originalEvent.dataTransfer?.types ?? []).includes('Files');

/**
 * Set up the Upload page after Turbo rendered it (resources/js/app.js). Returns the teardown run before the next
 * render: it unbinds everything bound here (uploads already running are not affected).
 *
 * @returns {() => (Promise<void>|undefined)} see initDeleteDialog()'s destroy
 */
export function initUploadPage() {
    const $upload = $('#upload');
    const $dropZone = $('#drop-zone');
    const $input = $('#file-input');
    const ns = '.ephUploadPage';

    const config = {
        url: $upload.data('url'),
        maxBytes: Number($upload.data('max-bytes')),
        tooLargeMessage: `The file must not be larger than ${$upload.data('max-size')}.`,
    };
    const uploadFiles = (files) => Array.from(files).forEach((file) => uploadFile(file, config));

    let active = true;
    const showEmpty = () => toggleRecentEmpty(true);

    // Delete from "Recently uploaded" through the same dialog as My files.
    const destroyDeleteDialog = initDeleteDialog({ onEmpty: showEmpty });

    // Preview from "Recently uploaded"; a file found gone meanwhile loses its row as after a delete.
    const destroyPreview = initFilePreview({
        onGone: ($row) => {
            window.Ephemera.adjustActiveFileCount(-1);
            removeFileRow($row, $row.parent()[0], { focusOn: '.js-preview-file', onEmpty: showEmpty, isActive: () => active });
        },
    });

    $input.on(`change${ns}`, () => {
        uploadFiles($input[0].files);
        // Allow choosing the same file again.
        $input.val('');
    });

    // On this page the shell's Upload button opens the file picker instead of reloading the page.
    $('[data-shell-upload]').on(`click${ns}`, (event) => {
        event.preventDefault();
        $input.trigger('click');
    });

    /* Drag and drop */

    // A file dropped next to the drop zone must not make the browser open it and leave the page.
    $(document).on(`dragover${ns} drop${ns}`, (event) => {
        if (carriesFiles(event)) {
            event.preventDefault();
        }
    });

    $dropZone
        .on(`dragenter${ns} dragover${ns}`, (event) => {
            if (!carriesFiles(event)) {
                return;
            }
            event.preventDefault();
            event.originalEvent.dataTransfer.dropEffect = 'copy';

            const count = Array.from(event.originalEvent.dataTransfer.items ?? []).filter((item) => item.kind === 'file').length;
            $('[data-drag-count]').text(count > 0 ? plural(count, 'file', 'files') : '');
            $dropZone.addClass('is-over');
        })
        .on(`dragleave${ns}`, (event) => {
            // Moving onto a child element also fires dragleave.
            if (!$dropZone[0].contains(event.originalEvent.relatedTarget)) {
                $dropZone.removeClass('is-over');
            }
        })
        .on(`drop${ns}`, (event) => {
            event.preventDefault();
            $dropZone.removeClass('is-over');
            uploadFiles(event.originalEvent.dataTransfer.files);
        });

    return () => {
        active = false;
        destroyPreview();
        $(document).off(ns);
        $input.off(ns);
        $dropZone.off(ns).removeClass('is-over');
        $('[data-shell-upload]').off(ns);

        return destroyDeleteDialog();
    };
}
