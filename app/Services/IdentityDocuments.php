<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Stores identity photos safely:
 * 1. the picture is decoded and drawn again as a fresh JPEG, which drops camera data
 *    (GPS location, device) and anything hidden inside the file;
 * 2. the result is encrypted with APP_KEY;
 * 3. it is written to the private "kyc" disk, which has no public URL.
 * It can only be read back through this class, by code that has checked who is asking.
 */
class IdentityDocuments
{
    private const MAX_SIDE = 2000;

    public function store(UploadedFile $file, int $artistProfileId): array
    {
        $jpeg = $this->cleanImage($file->getRealPath());
        $path = $artistProfileId . '/' . Str::uuid() . '.enc';
        Storage::disk('kyc')->put($path, Crypt::encryptString($jpeg));

        return ['path' => $path, 'mime' => 'image/jpeg', 'size' => strlen($jpeg), 'uploaded_at' => now()->toIso8601String()];
    }

    /** The decrypted JPEG bytes. */
    public function read(string $path): string
    {
        return Crypt::decryptString(Storage::disk('kyc')->get($path));
    }

    public function delete(?string $path): void
    {
        if ($path) {
            Storage::disk('kyc')->delete($path);
        }
    }

    private function cleanImage(string $source): string
    {
        $image = @imagecreatefromstring((string) file_get_contents($source));
        if (!$image) {
            throw new RuntimeException('Not a readable image.');
        }

        // Phones store "rotate me" in the camera data; apply it before that data is dropped.
        $orientation = function_exists('exif_read_data') ? (@exif_read_data($source)['Orientation'] ?? 1) : 1;
        $image = match ((int) $orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };

        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, self::MAX_SIDE / max($width, $height));
        if ($scale < 1) {
            $image = imagescale($image, (int) round($width * $scale), (int) round($height * $scale));
        }

        ob_start();
        imagejpeg($image, null, 85);

        return (string) ob_get_clean();
    }
}
