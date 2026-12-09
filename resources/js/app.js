import 'bootstrap/dist/css/bootstrap.min.css';
import * as bootstrap from 'bootstrap';
import $ from 'jquery';

window.bootstrap = bootstrap;
window.$ = window.jQuery = $;

// Send the CSRF token and ask for JSON errors on every AJAX request.
$.ajaxSetup({
    headers: {
        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
        Accept: 'application/json',
    },
});

/**
 * Show a Bootstrap toast.
 *
 * @param {string} message plain text (not HTML)
 * @param {'success'|'danger'|'warning'|'info'} variant
 */
window.showToast = function (message, variant = 'success') {
    const $toast = $('<div class="toast align-items-center border-0" role="alert" aria-atomic="true"></div>')
        .addClass(`text-bg-${variant}`)
        .append(
            $('<div class="d-flex"></div>').append(
                $('<div class="toast-body"></div>').text(message),
                '<button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>',
            ),
        );

    $('#toast-container').append($toast);
    $toast.on('hidden.bs.toast', () => $toast.remove());
    bootstrap.Toast.getOrCreateInstance($toast[0]).show();
};
