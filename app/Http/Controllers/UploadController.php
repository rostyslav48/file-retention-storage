<?php

namespace App\Http\Controllers;

use App\Enums\FileType;
use App\Http\Requests\StoreFileRequest;
use App\Models\StoredFile;
use App\Services\FileUploader;
use App\Support\Retention;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;

class UploadController extends Controller
{
    /** How many files "Recently uploaded" shows. */
    public const RECENT_LIMIT = 3;

    public function create(): View
    {
        // Newest first; the id breaks ties between uploads in the same second. No relations to load.
        $recentFiles = StoredFile::active()
            ->latest()
            ->latest(/** @see StoredFile::$id */ 'id')
            ->limit(self::RECENT_LIMIT)
            ->get();

        return view('upload', [
            'fileTypes' => FileType::cases(),
            'maxSizeKb' => config()->integer('files.max_size_kb'),
            'retentionLabel' => Retention::label(),
            'recentFiles' => $recentFiles,
            'recentLimit' => self::RECENT_LIMIT,
        ]);
    }

    public function store(StoreFileRequest $request, FileUploader $uploader): JsonResponse
    {
        /** @var UploadedFile $upload */
        $upload = $request->file('file');

        $file = $uploader->upload($upload);

        return response()->json([
            'data' => [
                'uuid' => $file->uuid,
                'original_name' => $file->original_name,
                'mime_type' => $file->mime_type,
                'size_bytes' => $file->size_bytes,
                'created_at' => $file->created_at->toIso8601String(),
                'expires_at' => $file->expires_at->toIso8601String(),
                'download_url' => route('files.download', $file->uuid),
                'content_url' => route('files.content', $file->uuid),
            ],
        ], 201);
    }
}
