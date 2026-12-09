<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Deletes files past their retention period. Stub: implemented in piece P3.
 */
class PurgeExpiredFiles extends Command
{
    protected $signature = 'files:purge-expired';

    protected $description = 'Delete files whose retention period has passed';

    public function handle(): int
    {
        $this->warn('files:purge-expired is not implemented yet.');

        return self::SUCCESS;
    }
}
