<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

class UploadController extends Controller
{
    public function create(): View
    {
        return view('upload');
    }

    /** Stub: implemented in piece P1. */
    public function store(): JsonResponse
    {
        abort(501);
    }
}
