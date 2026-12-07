<?php

use App\Models\User;

return [

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'web'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'users'),
    ],

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],
    ],

    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => env('AUTH_MODEL', User::class),
        ],
    ],

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

    'admin_bootstrap_password' => env('CMS_ADMIN_BOOTSTRAP_PASSWORD'),

    'dnd_bootstrap_password' => env('CMS_DND_BOOTSTRAP_PASSWORD'),

    'permits_licenses_bootstrap_password' => env('CMS_PERMITS_LICENSES_BOOTSTRAP_PASSWORD'),

    'bir_bootstrap_password' => env('CMS_BIR_BOOTSTRAP_PASSWORD'),

    'sales_support_bootstrap_password' => env('CMS_SALES_SUPPORT_BOOTSTRAP_PASSWORD'),

    'inventory_bootstrap_password' => env('CMS_INVENTORY_BOOTSTRAP_PASSWORD'),

];
