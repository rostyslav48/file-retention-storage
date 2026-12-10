<?php

/*
|--------------------------------------------------------------------------
| Authentication
|--------------------------------------------------------------------------
|
| The app has no authentication and no user accounts. Laravel merges its own
| auth defaults into this file, so the "web" guard is replaced here by the
| "none" driver (registered in AppServiceProvider): a request guard that
| never resolves a user and never loads a user provider or model. The
| database session handler still asks the guard for the current id on every
| write and stores null in `sessions.user_id`. The framework's default user
| provider and password broker entries are still merged in (see
| `php artisan config:show auth`), but nothing reads them.
|
*/

return [

    'defaults' => [
        'guard' => 'web',
        'passwords' => null,
    ],

    'guards' => [
        'web' => [
            'driver' => 'none',
        ],
    ],

];
