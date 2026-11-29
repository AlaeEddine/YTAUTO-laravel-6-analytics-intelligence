<?php

return [

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'l6-web'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'l6-users'),
    ],

    'guards' => [
        'l6-web' => [
            'driver' => 'session',
            'provider' => 'l6-users',
        ],
    ],

    'providers' => [
        'l6-users' => [
            'driver' => 'eloquent',
            'model' => App\Models\L6User::class,
        ],
    ],

    'passwords' => [
        'l6-users' => [
            'provider' => 'l6-users',
            'table' => 'l6_password_reset_tokens',
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

];
