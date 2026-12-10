<?php

use App\Providers\AppServiceProvider;
use App\Providers\ViewServiceProvider;

return [
    AppServiceProvider::class,
    // After AppServiceProvider, so its pagination view replaces the Bootstrap one set there.
    ViewServiceProvider::class,
];
