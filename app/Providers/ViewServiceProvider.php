<?php

namespace App\Providers;

use App\View\Composers\AppShellComposer;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * Presentation wiring for the Ephemera UI: the shell's view composer and the pagination view.
 */
class ViewServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        View::composer('layouts.app', AppShellComposer::class);

        Paginator::defaultView('vendor.pagination.ephemera');
    }
}
