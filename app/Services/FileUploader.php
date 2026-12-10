<?php

namespace App\Services;

use App\Models\StoredFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Stores an uploaded file and records it.
 */
class FileUploader
{
    private const MAX_NAME_LENGTH = 255;

    public function __construct(private readonly FileTypeDetector $detector) {}

    /**
     * Streams the (already validated) file to storage, then inserts its row.
     * If the insert fails, the object is removed again and the error is rethrown.
     *
     * @throws Throwable
     */
    public function upload(UploadedFile $upload): StoredFile
    {
        // From the content, not the client's file name.
        $type = $this->detector->detect($upload)
            ?? throw new InvalidArgumentException('Unsupported file type.');

        $file = new StoredFile([
            /** @see StoredFile::$uuid */
            'uuid' => (string) Str::uuid(),
            /** @see StoredFile::$original_name */
            'original_name' => $this->originalName($upload),
            /** @see StoredFile::$mime_type */
            'mime_type' => $type->mimeType(),
            /** @see StoredFile::$extension */
            'extension' => $type->value,
            /** @see StoredFile::$size_bytes */
            'size_bytes' => (int) $upload->getSize(),
        ]);

        $disk = Storage::disk(config()->string('files.disk'));
        $key = $file->storageKey();

        // putFileAs() reads the file as a stream.
        if ($disk->putFileAs(dirname($key), $upload, basename($key), ['ContentType' => $type->mimeType()]) === false) {
            throw new RuntimeException("Could not store object [{$key}].");
        }

        try {
            $file->saveOrFail();
        } catch (Throwable $e) {
            // A failed cleanup is only reported, so it does not hide the original error.
            rescue(fn () => $disk->delete($key));

            throw $e;
        }

        return $file;
    }

    /**
     * The client's file name, made safe to store: valid UTF-8 that fits the column.
     */
    private function originalName(UploadedFile $upload): string
    {
        $name = mb_scrub($upload->getClientOriginalName(), 'UTF-8');

        if (mb_strlen($name) <= self::MAX_NAME_LENGTH) {
            return $name;
        }

        // Shorten the base name and keep the extension.
        $extension = mb_substr(pathinfo($name, PATHINFO_EXTENSION), 0, 10);
        $suffix = $extension === '' ? '' : ".{$extension}";

        return mb_substr($name, 0, self::MAX_NAME_LENGTH - mb_strlen($suffix)).$suffix;
    }
}
