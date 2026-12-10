<?php

namespace App\Providers;

use App\Contracts\NotificationPublisher;
use App\Services\AmqpNotificationPublisher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(NotificationPublisher::class, AmqpNotificationPublisher::class);
    }

    public function boot(): void
    {
        // In every environment: a relation must be eager-loaded (with() / load()), never fetched lazily.
        Model::preventLazyLoading();

        // No authentication (config/auth.php): the "web" guard never resolves a user.
        Auth::viaRequest('none', fn (): null => null);
    }
}
