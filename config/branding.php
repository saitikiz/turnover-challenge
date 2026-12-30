<?php

return [
    'slogan' => env('APP_SLOGAN', ''),
    'admin_name' => env('ADMIN_NAME') ?: env('APP_NAME', 'Yönetim Paneli'),
    'admin_slogan' => env('ADMIN_SLOGAN') ?: env('APP_SLOGAN', ''),
    'logo' => env('BRAND_LOGO'),
    'challenge_title' => env('CHALLENGE_TITLE', 'Çevrim Yarışması'),
    'countdown_label' => env('CHALLENGE_COUNTDOWN_LABEL', 'ÖDÜL KAZANMANA KALAN SÜRE'),
    'upcoming_label' => env('CHALLENGE_UPCOMING_LABEL', 'BAŞLAMASINA KALAN SÜRE'),
];
