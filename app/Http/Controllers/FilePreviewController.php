<?php

namespace App\Http\Controllers;

use App\Models\StoredFile;
use App\Support\ContentDisposition;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Serves a file's bytes from the app's own origin, so the preview can fetch them without CORS on storage.
 * Download stays a presigned redirect; this is only for showing the file in the page.
 */
class FilePreviewController extends Controller
{
    private const CHUNK_BYTES = 64 * 1024;

    public function __invoke(string $uuid): StreamedResponse
    {
        $file = StoredFile::active()->where(/** @see StoredFile::$uuid */ 'uuid', $uuid)->firstOrFail();

        $disk = Storage::disk(config()->string('files.disk'));
        $stream = $this->openStream($disk, $file);

        return response()->stream(function () use ($stream, $file): void {
            try {
                // Fixed-size chunks: fpassthru() may map or read a whole local file in one go.
                while (! feof($stream)) {
                    $chunk = fread($stream, self::CHUNK_BYTES);
                    if ($chunk === false) {
                        Log::warning('Preview stream broke off.', ['uuid' => $file->uuid]);
                        break;
                    }
                    echo $chunk;
                    flush();
                }
            } finally {
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $file->mime_type,
            'Content-Length' => (string) $file->size_bytes,
            'Content-Disposition' => ContentDisposition::inline($file),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            // If the file is opened directly, nothing inside it may run or load anything.
            'Content-Security-Policy' => "sandbox; default-src 'none'",
        ]);
    }

    /**
     * A missing object answers 404 (the file is effectively gone); unreachable storage answers 503.
     * Both are logged; the response never carries storage details.
     *
     * @return resource
     */
    private function openStream(Filesystem $disk, StoredFile $file)
    {
        try {
            $stream = $disk->readStream($file->storageKey());
        } catch (Throwable $e) {
            $stream = null;
            $error = $e;
        }

        if (is_resource($stream)) {
            return $stream;
        }

        try {
            $missing = ! $disk->exists($file->storageKey());
        } catch (Throwable $e) {
            $missing = false;
            $error ??= $e;
        }

        Log::error($missing ? 'Preview object is missing from storage.' : 'Preview could not read from storage.', [
            'uuid' => $file->uuid,
            'exception' => $error ?? null,
        ]);

        abort($missing ? 404 : 503);
    }
}
