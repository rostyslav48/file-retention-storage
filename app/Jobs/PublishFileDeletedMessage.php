<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Publishes the "file deleted" notification. Stub: implemented in piece P3.
 */
class PublishFileDeletedMessage implements ShouldQueue
{
    use Queueable;

    public function handle(): void {}
}
