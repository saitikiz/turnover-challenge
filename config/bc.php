<?php

return [
    'email' => env('BC_EMAIL'),
    'password' => env('BC_PASSWORD'),
    'totp_secret' => env('BC_TOTP'),

    'verify_ssl' => (bool) env('BC_VERIFY_SSL', true),
    'ca_bundle' => env('BC_CA_BUNDLE'),
    'connect_timeout' => 15,
    'timeout' => 60,

    'report' => [
        // Spor bahis tutarlarının (EquivalentAmount) çevrildiği para birimi
        'sport_currency' => env('BC_SPORT_CURRENCY', 'TRY'),
    ],
];
