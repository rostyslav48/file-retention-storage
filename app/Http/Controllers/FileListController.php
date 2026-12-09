<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class FileListController extends Controller
{
    /** Stub: implemented in piece P2. */
    public function index(): View
    {
        return view('files.index');
    }

    /** Stub: implemented in piece P2. */
    public function download(string $uuid): RedirectResponse
    {
        abort(501);
    }
}
