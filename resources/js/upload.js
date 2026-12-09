// Upload page: one AJAX request per file, each with its own progress bar and result row.
import $ from 'jquery';
import '../css/upload.css';

const $upload = $('#upload');
const $dropZone = $('#drop-zone');
const $input = $('#file-input');
const $list = $('#upload-list');

const url = $upload.data('url');
const maxBytes = Number($upload.data('max-bytes'));
const tooLargeMessage = `The file must not be larger than ${$upload.data('max-size')}.`;

function createRow(file) {
    const $row = $($('#upload-row').prop('content').firstElementChild.cloneNode(true));
    $row.find('.upload-name').text(file.name);
    $list.prepend($row);

    return $row;
}

function setProgress($row, percent) {
    $row.find('.progress').attr('aria-valuenow', percent);
    $row.find('.progress-bar').css('width', `${percent}%`).text(`${percent}%`);
}

function finishRow($row, succeeded, message) {
    $row.find('.progress').remove();
    $row.find('.upload-state')
        .removeClass('text-bg-secondary')
        .addClass(succeeded ? 'text-bg-success' : 'text-bg-danger')
        .text(succeeded ? 'Uploaded' : 'Failed');

    return $row.find('.upload-message')
        .removeClass('d-none')
        .addClass(succeeded ? 'text-body-secondary' : 'text-danger')
        .text(message);
}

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
    const $row = createRow(file);

    // Checked again by the server; this only avoids sending a file that cannot be accepted.
    if (file.size > maxBytes) {
        finishRow($row, false, tooLargeMessage);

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
                    setProgress($row, Math.round((event.loaded / event.total) * 100));
                }
            });

            return xhr;
        },
    })
        .done((response) => {
            const expiresAt = new Date(response.data.expires_at).toLocaleString();

            finishRow($row, true, `Available until ${expiresAt}. `).append(
                $('<a></a>').attr('href', response.data.download_url).text('Download'),
            );
        })
        .fail((xhr) => finishRow($row, false, errorMessage(xhr)));
}

function uploadFiles(files) {
    Array.from(files).forEach(uploadFile);
}

$input.on('change', () => {
    uploadFiles($input[0].files);
    // Allow choosing the same file again.
    $input.val('');
});

const carriesFiles = (event) => event.originalEvent.dataTransfer?.types.includes('Files');

// A file dropped next to the drop zone must not make the browser open it and leave the page.
$(document).on('dragover drop', (event) => {
    if (carriesFiles(event)) {
        event.preventDefault();
    }
});

$dropZone
    .on('dragenter dragover', (event) => {
        event.preventDefault();
        $dropZone.addClass('is-dragover');
    })
    .on('dragleave', (event) => {
        // Moving onto a child element also fires dragleave.
        if (!$dropZone[0].contains(event.originalEvent.relatedTarget)) {
            $dropZone.removeClass('is-dragover');
        }
    })
    .on('drop', (event) => {
        event.preventDefault();
        $dropZone.removeClass('is-dragover');
        uploadFiles(event.originalEvent.dataTransfer.files);
    });
