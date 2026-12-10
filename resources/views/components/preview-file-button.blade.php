@props(['file', 'size'])

{{-- The file name in a file row: opens <x-preview-dialog> (resources/js/file-preview.js). Stretched over the whole row
     (.eph-rowbtn in app.css), so a click anywhere on the row opens the preview. Mirrored by previewButton() in
     resources/js/upload.js for rows built after an upload; keep both in sync. --}}
<button type="button"
        {{ $attributes->class(['eph-rowbtn', 'js-preview-file']) }}
        title="{{ $file->original_name }}"
        aria-haspopup="dialog"
        data-name="{{ $file->original_name }}"
        data-mime="{{ $file->mime_type }}"
        data-size="{{ $size }}"
        data-expires-at="{{ $file->expires_at->toIso8601String() }}"
        data-content-url="{{ route('files.content', $file->uuid) }}"
        data-download-url="{{ route('files.download', $file->uuid) }}">{{ $file->original_name }}</button>
