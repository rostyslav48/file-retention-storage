<?php

namespace App\Http\Controllers;

use App\Enums\DeletionReason;
use App\Models\StoredFile;
use App\Services\FileDeleter;
use Illuminate\Http\Response;

class DeleteFileController extends Controller
{
    public function __invoke(string $uuid, FileDeleter $deleter): Response
    {
        $file = StoredFile::active()->where(/** @see StoredFile::$uuid */ 'uuid', $uuid)->firstOrFail();

        // false: a concurrent request or the sweep deleted it first.
        abort_unless($deleter->delete($file, DeletionReason::Manual), 404);

        return response()->noContent();
    }
}
