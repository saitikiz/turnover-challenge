<?php

namespace App\Support;

class BrandLogo
{
    public static function url(): ?string
    {
        $file = trim((string) config('branding.logo'));
        if (! preg_match('/\A[a-z0-9][a-z0-9._-]*\.(png|jpe?g|webp|gif)\z/i', $file)) {
            return null;
        }

        $relative = 'storage/logos/'.$file;
        $path = public_path($relative);
        if (! is_file($path) || ! is_readable($path) || ! @getimagesize($path)) {
            return null;
        }

        return asset($relative).'?v='.filemtime($path);
    }
}
