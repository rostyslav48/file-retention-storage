@props(['file'])

{{-- Opens <x-delete-dialog> (resources/js/delete-file.js). --}}
<button type="button"
        {{ $attributes->class(['eph-iconbtn', 'eph-iconbtn--danger', 'js-delete-file']) }}
        data-url="{{ route('files.destroy', $file->uuid) }}"
        data-name="{{ $file->original_name }}"
        aria-label="Delete {{ $file->original_name }}"
        aria-haspopup="dialog">
    <i class="bi bi-trash3" aria-hidden="true"></i>
</button>
