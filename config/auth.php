<?php

/*
 * Logging in, with Laravel's session guard. Users are not Eloquent models: they live in the
 * Drupal-shaped users tables, which App\Account\AccountUserProvider (the "accounts" driver,
 * registered in AppServiceProvider) reads. Password resets are not offered.
 */
return [

    'defaults' => [
        'guard' => 'web',
    ],

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'accounts',
        ],
    ],

    'providers' => [
        'accounts' => [
            'driver' => 'accounts',
        ],
    ],

];
