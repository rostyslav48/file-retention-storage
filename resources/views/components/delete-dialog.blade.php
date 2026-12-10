{{-- Confirm dialog for `.js-delete-file` buttons (resources/js/delete-file.js): centred on desktop, bottom sheet below 768px. --}}
<div class="modal fade eph-confirm" id="delete-dialog" tabindex="-1"
     aria-labelledby="delete-dialog-title" aria-describedby="delete-dialog-text" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <span class="eph-confirm__handle" aria-hidden="true"></span>
            <h2 class="modal-title eph-headline" id="delete-dialog-title">Delete this file?</h2>
            <p class="eph-confirm__text" id="delete-dialog-text"></p>
            <div class="eph-confirm__actions">
                <button type="button" class="eph-btn eph-btn--text eph-confirm__cancel" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="eph-btn eph-confirm__delete" data-confirm-delete>Delete</button>
            </div>
        </div>
    </div>
</div>
