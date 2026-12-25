<?php

namespace App\Services\BC;

/**
 * Google Authenticator uyumlu TOTP (RFC 6238, SHA1, 6 hane, 30 sn).
 * Harici paket gerektirmez; hash_hmac + kendi base32 cozucusu kullanir.
 */
class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function base32Decode(string $b32): string
    {
        $b32 = strtoupper(preg_replace('/[\s\-=]/', '', $b32));
        $bits = '';
        for ($i = 0, $n = strlen($b32); $i < $n; $i++) {
            $pos = strpos(self::ALPHABET, $b32[$i]);
            if ($pos === false) {
                continue;
            }
            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }
        $bytes = '';
        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                $bytes .= chr(bindec($chunk));
            }
        }

        return $bytes;
    }

    public static function generate(string $secret, ?int $timestamp = null): string
    {
        $timestamp ??= time();
        $counter = intdiv($timestamp, 30);
        $key = self::base32Decode($secret);

        $binCounter = pack('J', $counter);                 // 64-bit big-endian
        $hash = hash_hmac('sha1', $binCounter, $key, true);

        $offset = ord($hash[19]) & 0x0F;                   // dynamic truncation
        $part = (
            ((ord($hash[$offset]) & 0x7F) << 24) |
            ((ord($hash[$offset + 1]) & 0xFF) << 16) |
            ((ord($hash[$offset + 2]) & 0xFF) << 8) |
             (ord($hash[$offset + 3]) & 0xFF)
        );

        return str_pad((string) ($part % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Pencere sonuna 4 sn'den az kaldiysa bir sonraki pencereyi bekler;
     * boylece istek sunucuya varmadan kod degismez.
     */
    public static function safe(string $secret): string
    {
        $now = time();
        $remaining = 30 - ($now % 30);
        if ($remaining < 4) {
            sleep($remaining + 1);
            $now = time();
        }

        return self::generate($secret, $now);
    }
}
