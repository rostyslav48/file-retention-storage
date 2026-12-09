<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreFileRequest;
use App\Services\FileUploader;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;

class UploadController extends Controller
{
    public function create(): View
    {
        return view('upload', [
            'maxSizeKb' => config()->integer('files.max_size_kb'),
            'retentionMinutes' => config()->integer('files.retention_minutes'),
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
            ],
        ], 201);
    }
}
