<?php

return [
    'defaults' => [
        'guard' => 'api',
        'passwords' => 'users',
    ],

    'guards' => [
        'admin' => [
            'driver' => 'jwt',
            'provider' => 'admin',
        ],
        'api' => [
            'driver' => 'jwt',
            'provider' => 'users',
        ],
    ],

    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => App\Models\User::class,
        ],
        'admin' => [
            'driver' => 'eloquent',
            'model' => App\Models\Admin::class,
        ],
    ],

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => 'password_resets',
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    'password_timeout' => 10800,
    'otp' => [
        'expiry_minutes' => env('OTP_EXPIRY_MINUTES', 5),
        'max_attempts' => env('OTP_MAX_ATTEMPTS', 5),
        'rate_limit_per_hour' => env('OTP_RATE_LIMIT_PER_HOUR', 5),
        'rate_limit_per_day' => env('OTP_RATE_LIMIT_PER_DAY', 20),
        'code_length' => env('OTP_CODE_LENGTH', 6),
        'cleanup_buffer_hours' => env('OTP_CLEANUP_BUFFER_HOURS', 2),
    ],
];
