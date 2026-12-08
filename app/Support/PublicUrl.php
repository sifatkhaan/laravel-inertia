<?php

namespace App\Support;

class PublicUrl
{
    /**
     * Full URLs and paths starting with "/" (files in public/) are used as-is;
     * anything else is a path on the "public" storage disk.
     */
    public static function for(?string $path): ?string
    {
        if (!$path) {
            return null;
        }
        if (preg_match('#^(https?:)?//#', $path) || str_starts_with($path, '/')) {
            return $path;
        }

        return '/storage/' . ltrim($path, '/');
    }
}
