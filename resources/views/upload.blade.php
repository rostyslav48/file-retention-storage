@extends('layouts.app')

@section('title', 'Upload')

@push('scripts')
    @vite('resources/js/upload.js')
@endpush

@section('content')
    <h1 class="h3 mb-3">Upload files</h1>
@endsection
