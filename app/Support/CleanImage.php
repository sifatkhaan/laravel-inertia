<?php

namespace App\Support;

use App\Services\ArtworkImages;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Stores an uploaded picture for banners and the journal (step 6.1) as a new WebP made from its pixels only:
 * no camera location or other hidden data, and nothing in the file but an image. Wide pictures are scaled down.
 */
class CleanImage
{
    public static function store(UploadedFile $file, string $folder, int $maxWidth = 2000, string $field = 'image'): string
    {
        try {
            $clean = app(ArtworkImages::class)->prepare($file);
        } catch (RuntimeException) {
            throw ValidationException::withMessages([$field => __('Use a JPG, PNG or WebP picture.')]);
        }
        $image = match ($clean['extension']) {
            'png' => @imagecreatefrompng($clean['path']),
            'webp' => @imagecreatefromwebp($clean['path']),
            default => @imagecreatefromjpeg($clean['path']),
        };
        @unlink($clean['path']);
        if (!$image) {
            throw ValidationException::withMessages([$field => __('Use a JPG, PNG or WebP picture.')]);
        }
        if (imagesx($image) > $maxWidth) {
            $scaled = imagescale($image, $maxWidth);
            imagedestroy($image);
            $image = $scaled;
        }
        ob_start();
        imagewebp($image, null, 85);
        $bytes = ob_get_clean();
        imagedestroy($image);

        $path = trim($folder, '/') . '/' . Str::random(32) . '.webp';
        Storage::disk('public')->put($path, $bytes);

        return $path;
    }
}
