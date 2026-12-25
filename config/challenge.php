<?php

/*
| Yarışma etkinlikleri. Tarih, ödül ve kurallar etkinlik başına panelden yönetilir (bc_events tablosu).
*/
return [
    // Etkinlik günleri bu saat dilimine göredir.
    'timezone' => 'Europe/Istanbul',

    // Yeni etkinlik formunda hazır gelen dağılım: kazanan sayısı ve kişi başı ödül (₺), 1. sıradan başlayarak.
    'default_prizes' => [
        ['count' => 1, 'amount' => 20000],
        ['count' => 1, 'amount' => 15000],
        ['count' => 1, 'amount' => 10000],
        ['count' => 2, 'amount' => 5000],
        ['count' => 10, 'amount' => 2000],
        ['count' => 25, 'amount' => 1000],
        ['count' => 20, 'amount' => 500],
        ['count' => 20, 'amount' => 300],
        ['count' => 20, 'amount' => 200],
    ],
];
