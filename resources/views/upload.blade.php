@extends('layouts.app')

@section('title', 'Upload')

@push('scripts')
    @vite('resources/js/upload.js')
@endpush

@section('content')
    @php
        $maxSize = Illuminate\Support\Number::fileSize($maxSizeKb * 1024, maxPrecision: 1);
        // Whole hours read as hours ("24 hours", not "1 day").
        $retention = $retentionMinutes % 60 === 0
            ? Carbon\CarbonInterval::hours(intdiv($retentionMinutes, 60))
            : Carbon\CarbonInterval::minutes($retentionMinutes);
    @endphp

    <h1 class="h3 mb-3">Upload files</h1>

    <div id="upload" data-url="{{ route('files.store') }}" data-max-bytes="{{ $maxSizeKb * 1024 }}" data-max-size="{{ $maxSize }}">
        <label id="drop-zone" for="file-input" class="d-block w-100 bg-body border border-2 rounded-3 text-center p-5">
            <span class="d-block fs-5 mb-1">Drag and drop files here, or click to choose</span>
            <span class="d-block text-body-secondary">
                PDF or DOCX, up to {{ $maxSize }} each. Files are deleted after {{ $retention->forHumans() }}.
            </span>
        </label>
        <input id="file-input" type="file" class="visually-hidden" multiple
               accept=".pdf,.docx,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document">

        <ul id="upload-list" class="list-group mt-3" aria-live="polite"></ul>
    </div>

    <template id="upload-row">
        <li class="list-group-item">
            <div class="d-flex justify-content-between align-items-start gap-3">
                <span class="upload-name text-break fw-semibold"></span>
                <span class="upload-state badge text-bg-secondary">Uploading</span>
            </div>
            <div class="progress mt-2" role="progressbar" aria-label="Upload progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                <div class="progress-bar" style="width: 0%">0%</div>
            </div>
            <div class="upload-message small mt-1 d-none"></div>
        </li>
    </template>
@endsection
