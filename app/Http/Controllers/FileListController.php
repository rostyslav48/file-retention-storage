<?php

namespace App\Http\Controllers;

use App\Models\StoredFile;
use App\Support\Retention;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

class FileListController extends Controller
{
    private const PER_PAGE = 20;

    public function index(): View|RedirectResponse
    {
        $files = StoredFile::active()
            ->latest(/** @see StoredFile::$created_at */ 'created_at')
            ->latest(/** @see StoredFile::$id */ 'id')
            ->paginate(self::PER_PAGE);

        // Deletion and expiry shrink the list, so a previously valid page may no longer exist.
        if ($files->currentPage() > $files->lastPage()) {
            return redirect()->route('files.index', ['page' => $files->lastPage()]);
        }

        return view('files.index', [
            'files' => $files,
            'retentionLabel' => Retention::label(),
        ]);
    }

    /**
     * Redirect to a short-lived presigned URL; the bucket itself is private.
     */
    public function download(string $uuid): RedirectResponse
    {
        $file = StoredFile::active()->where(/** @see StoredFile::$uuid */ 'uuid', $uuid)->firstOrFail();

        $url = Storage::disk('s3_public')->temporaryUrl(
            $file->storageKey(),
            now()->addMinutes(config()->integer('files.presign_ttl_minutes')),
            ['ResponseContentDisposition' => $this->attachmentHeader($file)],
        );

        return redirect()->away($url);
    }

    /**
     * The object is named by UUID, so ask storage to serve it under the original name.
     */
    private function attachmentHeader(StoredFile $file): string
    {
        $name = str_replace(['/', '\\'], '_', $file->original_name);

        // Plain-ASCII variant for clients that ignore the UTF-8 `filename*` parameter.
        $fallback = (string) preg_replace('/[^\x20-\x7E]|%/', '_', Str::ascii($name));

        // A name with nothing transliterable (e.g. CJK only) would leave just ".pdf" or nothing.
        if (trim(pathinfo($fallback, PATHINFO_FILENAME)) === '') {
            $fallback = "download.{$file->extension}";
        }

        return HeaderUtils::makeDisposition(
            HeaderUtils::DISPOSITION_ATTACHMENT,
            $name,
            $fallback,
        );
    }
}
