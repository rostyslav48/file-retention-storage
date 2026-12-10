@php
    $onUpload = request()->routeIs('upload');
    $onFiles = request()->routeIs('files.*');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="color-scheme" content="dark">
    <meta name="theme-color" content="#131416">
    <title>@yield('title', 'Files') · Ephemera</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('scripts')
</head>
<body data-retention-seconds="{{ $retentionSeconds }}">
    <a class="visually-hidden-focusable eph-skip" href="#content">Skip to content</a>

    <div class="eph-shell">
        {{-- < 768px: top bar with the app name. --}}
        <header class="eph-topbar">
            @include('layouts.partials.brand')
        </header>

        {{-- ≥ 768px: sidebar. --}}
        <aside class="eph-side">
            @include('layouts.partials.brand')

            <div class="eph-side__upload">
                <a class="eph-btn eph-btn--upload" href="{{ route('upload') }}" data-shell-upload>
                    <i class="bi bi-plus-lg" aria-hidden="true"></i>
                    Upload
                </a>
            </div>

            <nav class="d-flex flex-column gap-1" aria-label="Main">
                <a @class(['eph-nav', 'is-active' => $onUpload]) href="{{ route('upload') }}" @if ($onUpload) aria-current="page" @endif>
                    <i class="bi bi-upload" aria-hidden="true"></i>
                    Upload
                </a>
                <a @class(['eph-nav', 'is-active' => $onFiles]) href="{{ route('files.index') }}" @if ($onFiles) aria-current="page" @endif>
                    <i class="bi bi-folder" aria-hidden="true"></i>
                    My files
                    <span class="eph-nav__count" data-active-file-count="{{ $activeFileCount }}">
                        <span class="visually-hidden">(</span><span data-count-value>{{ $activeFileCount }}</span><span class="visually-hidden"> active)</span>
                    </span>
                </a>
            </nav>

            <p class="eph-side__note">Files are deleted automatically {{ $retentionLabel }} after upload.</p>
        </aside>

        <main id="content" class="eph-panel" tabindex="-1">
            @yield('content')
        </main>
    </div>

    {{-- < 768px: bottom tab bar. --}}
    <nav class="eph-tabbar" aria-label="Main">
        <a @class(['eph-tab', 'is-active' => $onUpload]) href="{{ route('upload') }}" @if ($onUpload) aria-current="page" @endif>
            <span class="eph-tab__pill"><i class="bi bi-upload" aria-hidden="true"></i></span>
            Upload
        </a>
        <a @class(['eph-tab', 'is-active' => $onFiles]) href="{{ route('files.index') }}" @if ($onFiles) aria-current="page" @endif>
            <span class="eph-tab__pill"><i class="bi bi-folder" aria-hidden="true"></i></span>
            My files
        </a>
    </nav>

    {{-- < 768px: floating Upload button on My files while there is something listed. --}}
    @if ($onFiles && $activeFileCount > 0)
        <a class="eph-fab" href="{{ route('upload') }}" aria-label="Upload files" data-shell-upload>
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
        </a>
    @endif

    {{-- Use window.showToast(message, variant, { name, detail }) to add a snackbar (resources/js/app.js). --}}
    <div id="toast-container" class="eph-toasts" aria-live="polite"></div>
</body>
</html>
