<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Files') · {{ config('app.name') }}</title>
    @vite('resources/js/app.js')
    @stack('scripts')
</head>
<body class="bg-body-tertiary">
    <nav class="navbar navbar-expand navbar-dark bg-dark mb-4">
        <div class="container">
            <a class="navbar-brand" href="{{ route('upload') }}">{{ config('app.name') }}</a>
            <ul class="navbar-nav">
                <li class="nav-item">
                    <a @class(['nav-link', 'active' => request()->routeIs('upload')]) href="{{ route('upload') }}">Upload</a>
                </li>
                <li class="nav-item">
                    <a @class(['nav-link', 'active' => request()->routeIs('files.index')]) href="{{ route('files.index') }}">Files</a>
                </li>
            </ul>
        </div>
    </nav>

    <main class="container">
        @yield('content')
    </main>

    {{-- Use window.showToast(message, variant) to add a toast. --}}
    <div id="toast-container" class="toast-container position-fixed bottom-0 end-0 p-3" aria-live="polite"></div>
</body>
</html>
