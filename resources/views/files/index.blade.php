@extends('layouts.app')

@section('title', 'Files')

@push('scripts')
    @vite('resources/js/files.js')
@endpush

@section('content')
    <h1 class="h3 mb-3">Files</h1>

    @if ($files->isEmpty())
        <div class="card">
            <div class="card-body text-center py-5">
                <p class="text-body-secondary mb-3">No files yet.</p>
                <a class="btn btn-primary" href="{{ route('upload') }}">Upload a file</a>
            </div>
        </div>
    @else
        <div class="card mb-3">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col">Name</th>
                            <th scope="col">Type</th>
                            <th scope="col">Size</th>
                            <th scope="col">Uploaded at</th>
                            <th scope="col">Expires in</th>
                            <th scope="col" class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="files-table-body">
                        @foreach ($files as $file)
                            <tr data-uuid="{{ $file->uuid }}">
                                <td class="text-break" style="min-width: 12rem">{{ $file->original_name }}</td>
                                <td><span class="badge text-bg-secondary">{{ strtoupper($file->extension) }}</span></td>
                                <td class="text-nowrap">{{ Number::fileSize($file->size_bytes, maxPrecision: 1) }}</td>
                                <td class="text-nowrap">
                                    <time datetime="{{ $file->created_at->toIso8601String() }}">{{ $file->created_at->format('Y-m-d H:i') }} UTC</time>
                                </td>
                                <td class="text-nowrap">
                                    {{ $file->expires_at->diffForHumans(['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE, 'short' => true, 'parts' => 2]) }}
                                </td>
                                <td class="text-end text-nowrap">
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('files.download', $file->uuid) }}">Download</a>
                                    <button type="button"
                                            class="btn btn-sm btn-outline-danger js-delete-file"
                                            data-url="{{ route('files.destroy', $file->uuid) }}"
                                            data-name="{{ $file->original_name }}">Delete</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{ $files->links() }}
    @endif
@endsection
