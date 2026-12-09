<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

class DeleteFileController extends Controller
{
    /** Stub: implemented in piece P3. */
    public function __invoke(string $uuid): Response
    {
        abort(501);
    }
}
