@extends('layouts.app')

@section('title', 'Files')

@push('scripts')
    @vite('resources/js/files.js')
@endpush

@section('content')
    <h1 class="h3 mb-3">Files</h1>
@endsection
