@extends('layouts.app')

@section('title', 'Upload')

@push('scripts')
    @vite('resources/js/upload.js')
@endpush

@section('content')
    @php
        $maxSize = Illuminate\Support\Number::fileSize($maxSizeKb * 1024, maxPrecision: 1);
        $typeLabel = collect($fileTypes)->map(fn ($type) => strtoupper($type->value))->implode(' · ');
        $accept = collect($fileTypes)->flatMap(fn ($type) => [".{$type->value}", $type->mimeType()])->implode(',');
        // Lets upload.js pick the file icon for a row built from the upload JSON (which has the MIME type).
        $extensions = collect($fileTypes)->mapWithKeys(fn ($type) => [$type->mimeType() => $type->value]);
    @endphp

    <div id="upload" class="up"
         data-url="{{ route('files.store') }}"
         data-destroy-url="{{ route('files.destroy', '__uuid__') }}"
         data-max-bytes="{{ $maxSizeKb * 1024 }}"
         data-max-size="{{ $maxSize }}"
         data-recent-limit="{{ $recentLimit }}"
         data-extensions="{{ $extensions->toJson() }}">

        <div class="up-head">
            <h1 class="eph-headline">Upload</h1>
            <ul class="up-chips" aria-label="Upload limits">
                <li class="up-chip">{{ $typeLabel }}</li>
                <li class="up-chip">Up to {{ $maxSize }} each</li>
                <li class="up-chip">Kept for {{ $retentionLabel }}</li>
            </ul>
        </div>

        <label id="drop-zone" class="up-drop" for="file-input">
            <span class="up-drop__icon"><i class="bi bi-upload" aria-hidden="true"></i></span>

            {{-- At rest. Desktop and touch screens get different wording. --}}
            <span class="up-drop__rest">
                <span class="up-drop__title up-drop__title--desktop">Drop files here</span>
                <span class="up-drop__title up-drop__title--touch">Tap to choose files</span>
                <span class="up-drop__or" aria-hidden="true">or</span>
                <span class="up-drop__choose" aria-hidden="true">Choose files</span>
                <span class="up-drop__hint up-drop__hint--desktop">You can drop several files at once. Each one uploads on its own.</span>
                <span class="up-drop__hint up-drop__hint--touch">You can pick several at once. Each one uploads on its own.</span>
            </span>

            {{-- While files are dragged over the zone. --}}
            <span class="up-drop__over" aria-hidden="true">
                <span class="up-drop__title">Drop to upload</span>
                <span class="up-drop__count" data-drag-count></span>
            </span>

            <input id="file-input" type="file" class="visually-hidden" multiple accept="{{ $accept }}">
        </label>

        <section class="up-recent" aria-labelledby="recent-title">
            <div class="up-recent__head">
                <h2 id="recent-title" class="up-recent__title">Recently uploaded</h2>
                <a class="up-recent__more" href="{{ route('files.index') }}" @if ($recentFiles->isEmpty()) hidden @endif data-recent-more>
                    See all<span class="up-recent__more-extra"> in My files</span>
                </a>
            </div>

            <p class="up-recent__empty" @if ($recentFiles->isNotEmpty()) hidden @endif data-recent-empty>
                Nothing here yet. Files you upload show up here for {{ $retentionLabel }}.
            </p>

            <table class="up-table" @if ($recentFiles->isEmpty()) hidden @endif data-recent-table>
                <thead>
                    <tr>
                        <th scope="col">Name</th>
                        <th scope="col">Uploaded (UTC)</th>
                        <th scope="col">Size</th>
                        <th scope="col">Expires in</th>
                        <th scope="col"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody data-recent-body>
                    @foreach ($recentFiles as $file)
                        <tr class="up-row" data-uuid="{{ $file->uuid }}">
                            <th scope="row" class="up-row__name">
                                <div class="up-row__file">
                                    <x-file-icon :extension="$file->extension" />
                                    <span class="up-row__label" title="{{ $file->original_name }}">{{ $file->original_name }}</span>
                                </div>
                            </th>
                            <td class="up-row__uploaded">
                                <time datetime="{{ $file->created_at->toIso8601String() }}">{{ $file->created_at->utc()->format('j M Y, H:i') }}</time>
                            </td>
                            <td class="up-row__size">{{ Illuminate\Support\Number::fileSize($file->size_bytes, maxPrecision: 1) }}</td>
                            <td class="up-row__meter"><x-lifespan-meter :expires-at="$file->expires_at" /></td>
                            {{-- No whitespace between the buttons, like the rows upload.js builds (the cell is not a flex box). --}}
                            <td class="up-row__actions">
                                <a class="eph-iconbtn" href="{{ route('files.download', $file->uuid) }}" aria-label="Download {{ $file->original_name }}">
                                    <i class="bi bi-download" aria-hidden="true"></i>
                                </a><x-delete-file-button :file="$file" />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    </div>

    <x-delete-dialog />

    {{-- Upload progress: a floating panel on desktop, a collapsible card above the tab bar on phones. --}}
    <section id="upload-panel" class="up-panel" aria-labelledby="upload-panel-title" hidden>
        <div class="up-panel__head" data-panel-head>
            <h2 id="upload-panel-title" class="up-panel__title" aria-live="polite" data-panel-title></h2>
            <span class="up-panel__summary" data-panel-summary></span>
            <button type="button" class="eph-iconbtn up-panel__toggle" aria-expanded="false" aria-controls="upload-panel-list"
                    aria-label="Show uploads" data-panel-toggle>
                <i class="bi bi-chevron-up" aria-hidden="true"></i>
            </button>
            <button type="button" class="eph-iconbtn up-panel__close" aria-label="Close uploads panel" data-panel-close>
                <i class="bi bi-x-lg" aria-hidden="true"></i>
            </button>
        </div>
        <div class="up-panel__bar" aria-hidden="true"><span data-panel-bar></span></div>
        <ul id="upload-panel-list" class="up-panel__list" data-panel-list></ul>
        <div class="up-panel__foot" hidden data-panel-foot>
            <a class="eph-btn eph-btn--text" href="{{ route('files.index') }}">Go to My files</a>
        </div>
    </section>

    <template id="upload-row">
        <li class="up-item">
            <span class="eph-ficon" aria-hidden="true"></span>
            <span class="up-item__name"></span>
            <span class="up-item__state">
                <span class="up-ring" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                    <svg viewBox="0 0 22 22" aria-hidden="true" focusable="false">
                        <circle class="up-ring__track" cx="11" cy="11" r="8"></circle>
                        <circle class="up-ring__fill" cx="11" cy="11" r="8"></circle>
                    </svg>
                </span>
            </span>
            <span class="up-item__msg" hidden></span>
        </li>
    </template>
@endsection
