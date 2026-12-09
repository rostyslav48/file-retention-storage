<?php

namespace App\Console\Commands;

use App\Enums\DeletionReason;
use App\Models\StoredFile;
use App\Services\FileDeleter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class PurgeExpiredFiles extends Command
{
    protected $signature = 'files:purge-expired';

    protected $description = 'Delete files whose retention period has passed';

    public function handle(FileDeleter $deleter): int
    {
        $deleted = 0;
        $failed = 0;

        // chunkById, not chunk: deleting rows would shift offset-based pages and skip files.
        StoredFile::expired()->chunkById(100, function ($files) use ($deleter, &$deleted, &$failed): void {
            foreach ($files as $file) {
                try {
                    if ($deleter->delete($file, DeletionReason::Expired)) {
                        $deleted++;
                    }
                } catch (Throwable $e) {
                    // The row stays expired, so the next run retries it.
                    $failed++;
                    Log::error('Failed to delete expired file.', ['uuid' => $file->uuid, 'exception' => $e]);
                }
            }
        });

        $this->info("Deleted {$deleted} expired file(s), {$failed} failed.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
