<?php

namespace App\View\Composers;

use App\Models\StoredFile;
use App\Support\Retention;
use Illuminate\View\View;

/**
 * Data for the AppShell in layouts/app.blade.php: the active-file count and the retention note.
 */
class AppShellComposer
{
    public function compose(View $view): void
    {
        $view->with([
            // One COUNT(*) per page view; the shell is rendered once per request.
            'activeFileCount' => StoredFile::active()->count(),
            'retentionLabel' => Retention::label(),
            // Read by buildLifespanMeter() in resources/js/countdown.js.
            'retentionSeconds' => Retention::seconds(),
        ]);
    }
}
