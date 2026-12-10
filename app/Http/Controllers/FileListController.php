<?php

namespace App\Http\Controllers;

use App\Models\StoredFile;
use App\Support\ContentDisposition;
use App\Support\Retention;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;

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
            ['ResponseContentDisposition' => ContentDisposition::attachment($file)],
        );

        return redirect()->away($url);
    }
}
