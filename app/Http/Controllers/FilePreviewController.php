<?php

namespace App\Http\Controllers;

use App\Models\StoredFile;
use App\Support\ContentDisposition;
use Aws\Exception\AwsException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\Request;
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

    public function __invoke(Request $request, string $uuid): StreamedResponse
    {
        $file = StoredFile::active()->where(/** @see StoredFile::$uuid */ 'uuid', $uuid)->firstOrFail();

        $disk = Storage::disk(config()->string('files.disk'));

        // HEAD (the preview asks this for files it cannot show, to learn whether they are gone): one existence check
        // on storage, no object read. Same status codes and headers as the GET.
        if ($request->isMethod('HEAD')) {
            $this->assertStored($disk, $file);

            return response()->stream(static function (): void {}, 200, $this->headers($file));
        }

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
        }, 200, $this->headers($file));
    }

    /**
     * @return array<string, string>
     */
    private function headers(StoredFile $file): array
    {
        return [
            'Content-Type' => $file->mime_type,
            'Content-Length' => (string) $file->size_bytes,
            'Content-Disposition' => ContentDisposition::inline($file),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            // If the file is opened directly, nothing inside it may run or load anything.
            'Content-Security-Policy' => "sandbox; default-src 'none'",
        ];
    }

    /** 404 if the object is missing from storage, 503 if storage cannot tell; both logged as for a GET. */
    private function assertStored(Filesystem $disk, StoredFile $file): void
    {
        try {
            $missing = ! $disk->exists($file->storageKey());
        } catch (Throwable $e) {
            Log::error('Preview could not read from storage.', ['uuid' => $file->uuid, 'exception' => $e]);

            abort(503);
        }

        if ($missing) {
            Log::error('Preview object is missing from storage.', ['uuid' => $file->uuid]);

            abort(404);
        }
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

        // Storage that did not answer in time will not answer a second probe either: skip it,
        // so a hung storage costs one timeout, not two.
        if (isset($error) && $this->isConnectionError($error)) {
            $missing = false;
        } else {
            try {
                $missing = ! $disk->exists($file->storageKey());
            } catch (Throwable $e) {
                $missing = false;
                $error ??= $e;
            }
        }

        Log::error($missing ? 'Preview object is missing from storage.' : 'Preview could not read from storage.', [
            'uuid' => $file->uuid,
            'exception' => $error ?? null,
        ]);

        abort($missing ? 404 : 503);
    }

    /** Storage could not be reached or did not answer in time (as opposed to an S3 error response). */
    private function isConnectionError(Throwable $e): bool
    {
        for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof AwsException && $cause->isConnectionError()) {
                return true;
            }
        }

        return false;
    }
}
