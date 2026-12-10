<?php

namespace App\Events;

use App\Enums\DeletionReason;
use App\Models\StoredFile;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A file was deleted (manually or because it expired): its object is gone from storage
 * and its row is soft-deleted.
 *
 * Fired inside the deletion transaction; Laravel holds it until commit and drops it on rollback.
 */
class FileDeleted implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly StoredFile $file,
        public readonly DeletionReason $reason,
        public readonly CarbonInterface $deletedAt,
    ) {}
}
