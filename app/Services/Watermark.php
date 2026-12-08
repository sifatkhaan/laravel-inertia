<?php

namespace App\Services;

use App\Models\ArtistProfile;
use Illuminate\Support\Str;

/**
 * The see-through mark on large artwork pictures (step 2.2): site name and artist name, centred.
 * One PNG per artist name, made once and kept in storage/app/watermarks (not public).
 * GD cannot join Bangla letters, so the artist name is written in Latin letters (সিফাত খান → Sifat Khan).
 */
class Watermark
{
    public const FONT = 'fonts/HindSiliguri-SemiBold-latin.ttf';

    public function pathFor(?ArtistProfile $artist): string
    {
        $name = $artist ? $this->latinName($artist->display_name) : '';
        $directory = storage_path('app/watermarks');
        $path = $directory . '/' . ($artist?->id ?? 0) . '-' . substr(md5('v1|' . $name), 0, 12) . '.png';

        if (!is_file($path)) {
            if (!is_dir($directory)) {
                mkdir($directory, 0755, true);
            }
            $this->draw($name, $path);
        }

        return $path;
    }

    public function latinName(string $name): string
    {
        $latin = trim(preg_replace('/[^A-Za-z0-9 .\'-]+/', '', Str::ascii($name)) ?? '');

        return Str::limit(Str::title($latin), 40, '');
    }

    private function draw(string $artistName, string $path): void
    {
        $font = resource_path(self::FONT);
        $lines = [['BORNO BILASH', 96]];
        if ($artistName !== '') {
            $lines[] = ['© ' . $artistName, 56];
        }

        $width = 1600;
        $height = $artistName !== '' ? 300 : 180;
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagealphablending($image, true);

        $white = imagecolorallocatealpha($image, 255, 255, 255, 0);
        $shadow = imagecolorallocatealpha($image, 0, 0, 0, 60);
        $y = 120;
        foreach ($lines as [$text, $size]) {
            $box = imagettfbbox($size, 0, $font, $text);
            $x = (int) (($width - ($box[2] - $box[0])) / 2);
            // A soft dark edge keeps the light letters readable on pale paintings.
            foreach ([[-3, 0], [3, 0], [0, -3], [0, 3], [3, 3]] as [$dx, $dy]) {
                imagettftext($image, $size, 0, $x + $dx, $y + $dy, $shadow, $font, $text);
            }
            imagettftext($image, $size, 0, $x, $y, $white, $font, $text);
            $y += 130;
        }

        imagesavealpha($image, true);
        imagepng($image, $path);
        imagedestroy($image);
    }
}
