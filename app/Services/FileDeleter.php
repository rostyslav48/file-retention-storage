<?php

namespace App\Services;

use App\Enums\DeletionReason;
use App\Jobs\PublishFileDeletedMessage;
use App\Models\StoredFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Deletes a stored file (manual or expired): object first, then the row, then the notification.
 */
class FileDeleter
{
    public function __construct(private readonly FileDeletedMessageBuilder $messages) {}

    /**
     * Safe to call concurrently for the same file: only the caller that actually
     * marks the row as deleted queues a notification.
     *
     * @return bool false if the file had already been deleted by someone else
     *
     * @throws \Throwable if the object could not be removed (the row is left untouched)
     */
    public function delete(StoredFile $file, DeletionReason $reason): bool
    {
        // Removing an object that is already gone succeeds, so retries and races are harmless here.
        if (! Storage::disk(config()->string('files.disk'))->delete($file->storageKey())) {
            throw new RuntimeException("Could not delete object {$file->storageKey()} from storage.");
        }

        return DB::transaction(function () use ($file, $reason): bool {
            $deletedAt = now();

            // Conditional update (the soft-delete scope adds `deleted_at IS NULL`):
            // the row lock lets exactly one concurrent caller see an affected row.
            $claimed = StoredFile::query()->whereKey($file->getKey())->update([
                'deleted_at' => $deletedAt,
                'deletion_reason' => $reason->value,
            ]);

            if ($claimed === 0) {
                return false;
            }

            PublishFileDeletedMessage::dispatch($this->messages->build($file, $reason, $deletedAt))
                ->onConnection('database')
                ->afterCommit();

            return true;
        });
    }
}
