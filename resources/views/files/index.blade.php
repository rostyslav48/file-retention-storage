@extends('layouts.app')

@section('title', 'My files')

@push('scripts')
    @vite('resources/js/files.js')
@endpush

@php
    $total = $files->total();
@endphp

@section('content')
    <div class="files-head">
        <div class="files-head__title">
            <h1 class="eph-headline">My files</h1>
            <span class="files-head__count" data-files-total="{{ $total }}">
                <span data-files-count-label>{{ $total }} {{ Str::plural('file', $total) }}</span><span class="files-head__order-inline"> · newest first</span>
            </span>
        </div>
        <span class="files-head__order">
            <i class="bi bi-arrow-down" aria-hidden="true"></i>
            Newest first
        </span>
    </div>

    @if ($files->isEmpty())
        <div class="files-empty">
            <span class="files-empty__icon"><i class="bi bi-folder" aria-hidden="true"></i></span>
            <h2 class="files-empty__title">No files right now</h2>
            <p class="files-empty__text">Uploaded files show up here and are deleted automatically {{ $retentionLabel }} later.</p>
            <a class="eph-btn eph-btn--primary files-empty__cta" href="{{ route('upload') }}">Upload files</a>
        </div>
    @else
        <div class="files">
            <table class="files-table">
                <thead>
                    <tr>
                        <th scope="col" class="files-table__name">Name</th>
                        <th scope="col" class="files-table__uploaded">Uploaded (UTC)</th>
                        <th scope="col" class="files-table__size">Size</th>
                        <th scope="col" class="files-table__expires">Expires in</th>
                        <th scope="col" class="files-table__actions"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody id="files-table-body">
                    @foreach ($files as $file)
                        @php
                            $size = Number::fileSize($file->size_bytes, maxPrecision: 1);
                            $uploadedAt = $file->created_at->copy()->utc();
                        @endphp
                        <tr data-uuid="{{ $file->uuid }}">
                            <th scope="row" class="files-table__name">
                                <div class="files-name">
                                    <x-file-icon :extension="$file->extension" />
                                    <div class="files-name__body">
                                        <span class="files-name__text" title="{{ $file->original_name }}">{{ $file->original_name }}</span>
                                        {{-- Second line of the narrow (list) layout; hidden while the table columns show. --}}
                                        <div class="files-name__meta">
                                            <span class="files-name__size">{{ $size }}</span>
                                            <x-lifespan-meter :expires-at="$file->expires_at" />
                                        </div>
                                    </div>
                                </div>
                            </th>
                            <td class="files-table__uploaded">
                                <time datetime="{{ $uploadedAt->toIso8601String() }}">{{ $uploadedAt->format('j M Y, H:i') }}</time>
                            </td>
                            <td class="files-table__size">{{ $size }}</td>
                            <td class="files-table__expires">
                                <x-lifespan-meter :expires-at="$file->expires_at" />
                            </td>
                            <td class="files-table__actions">
                                <div class="files-actions">
                                    <a class="eph-iconbtn"
                                       href="{{ route('files.download', $file->uuid) }}"
                                       aria-label="Download {{ $file->original_name }}">
                                        <i class="bi bi-download" aria-hidden="true"></i>
                                    </a>
                                    <x-delete-file-button :file="$file" />
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{ $files->links() }}

        <x-delete-dialog />
    @endif
@endsection
