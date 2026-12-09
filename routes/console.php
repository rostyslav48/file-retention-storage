<?php

use App\Console\Commands\PurgeExpiredFiles;
use Illuminate\Support\Facades\Schedule;

// Scheduled tasks (run by the `scheduler` container via `php artisan schedule:work`).

// The overlap lock expires after 10 minutes (default: 24 h), so a scheduler killed
// mid-run cannot stall the sweep for a day.
Schedule::command(PurgeExpiredFiles::class)->everyMinute()->withoutOverlapping(10);
