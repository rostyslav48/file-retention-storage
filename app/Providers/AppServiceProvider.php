<?php

namespace App\Providers;

use App\Contracts\NotificationPublisher;
use App\Services\AmqpNotificationPublisher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(NotificationPublisher::class, AmqpNotificationPublisher::class);
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();

        // In every environment: a relation must be eager-loaded (with() / load()), never fetched lazily.
        Model::preventLazyLoading();
    }
}
