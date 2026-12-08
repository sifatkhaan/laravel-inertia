<?php

namespace App\Services;

use App\Models\Artwork;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Artwork photos (step 2.2), before they are stored:
 *  - turned the right way up (phone EXIF orientation), then saved again without any metadata,
 *    so GPS position, phone model and owner name never reach our disks;
 *  - fingerprinted (64-bit difference hash) to spot copies of work already on the site, even resized or re-saved;
 *  - reduced to one main colour and a colour family, for the colour filter.
 */
class ArtworkImages
{
    /** Bits (of 64) that may differ for two photos to count as the same picture. */
    public const SAME_PHOTO = 4;
    public const SIMILAR = 10;

    /**
     * @return array{path: string, extension: string, width: int, height: int, hash: string, color: string, family: string}
     *         `path` is a temporary file: the caller moves it into the media library.
     */
    public function prepare(UploadedFile|string $file): array
    {
        $path = $file instanceof UploadedFile ? $file->getRealPath() : $file;
        $info = @getimagesize($path);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new RuntimeException('Not a supported image.');
        }

        // Rotating a big photo briefly holds two copies in memory.
        $limit = ini_get('memory_limit');
        if ($limit !== '-1' && $this->bytes($limit) < 1024 * 1024 * 1024) {
            ini_set('memory_limit', '1024M');
        }

        $image = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
        };
        if (!$image instanceof GdImage) {
            throw new RuntimeException('The image could not be read.');
        }

        if ($info[2] === IMAGETYPE_JPEG) {
            $image = $this->upright($image, $path);
        }

        $hash = $this->differenceHash($image);
        [$color, $family] = $this->mainColour($image);

        // Saved again from pixels only: nothing of the original file's metadata survives.
        $extension = match ($info[2]) { IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', default => 'jpg' };
        $out = tempnam(sys_get_temp_dir(), 'art') . '.' . $extension;
        $saved = match ($extension) {
            'png' => (imagesavealpha($image, true) && imagepng($image, $out, 6)),
            'webp' => imagewebp($image, $out, 92),
            default => imagejpeg($image, $out, 92),
        };
        $width = imagesx($image);
        $height = imagesy($image);
        imagedestroy($image);
        if (!$saved) {
            throw new RuntimeException('The image could not be saved.');
        }

        return compact('extension', 'width', 'height', 'hash', 'color', 'family') + ['path' => $out];
    }

    /**
     * Keeps the fingerprint of a stored photo and compares it with every other artwork photo.
     * Matches are kept on the photo for the review team (step 2.5); the uploader is not told.
     *
     * @return list<array{artwork_id: int, artist_profile_id: int, distance: int}>
     */
    public function remember(Media $media, Artwork $artwork, string $hash, string $color, string $family): array
    {
        $matches = $this->similar($hash, exceptArtworkId: $artwork->id);

        DB::table('image_fingerprints')->updateOrInsert(
            ['media_id' => $media->id],
            ['artwork_id' => $artwork->id, 'artist_profile_id' => $artwork->artist_profile_id, 'hash' => $hash, 'created_at' => now()],
        );

        $media->setCustomProperty('color', $color)->setCustomProperty('color_family', $family)
            ->setCustomProperty('similar', $matches)->save();

        if ($matches) {
            activity('security')->performedOn($artwork)->withProperties(['media_id' => $media->id, 'matches' => $matches])
                ->log('possible copy');
        }

        return $matches;
    }

    /** The same picture is already on this artwork (re-uploads by mistake). */
    public function alreadyOnArtwork(Artwork $artwork, string $hash): bool
    {
        return DB::table('image_fingerprints')->where('artwork_id', $artwork->id)->pluck('hash')
            ->contains(fn (string $other) => self::distance($hash, $other) <= self::SAME_PHOTO);
    }

    /** @return list<array{artwork_id: int, artist_profile_id: int, distance: int}> nearest first */
    public function similar(string $hash, ?int $exceptArtworkId = null): array
    {
        $best = [];
        DB::table('image_fingerprints')->when($exceptArtworkId, fn ($q) => $q->where('artwork_id', '!=', $exceptArtworkId))
            ->orderBy('id')->select(['artwork_id', 'artist_profile_id', 'hash'])
            ->chunk(2000, function ($rows) use ($hash, &$best) {
                foreach ($rows as $row) {
                    $distance = self::distance($hash, $row->hash);
                    if ($distance <= self::SIMILAR && (!isset($best[$row->artwork_id]) || $distance < $best[$row->artwork_id]['distance'])) {
                        $best[$row->artwork_id] = ['artwork_id' => (int) $row->artwork_id, 'artist_profile_id' => (int) $row->artist_profile_id, 'distance' => $distance];
                    }
                }
            });

        return collect($best)->sortBy('distance')->values()->take(10)->all();
    }

    /** Number of differing bits between two 16-hex-digit hashes. */
    public static function distance(string $a, string $b): int
    {
        $bits = 0;
        foreach ([0, 8] as $start) {
            $x = hexdec(substr($a, $start, 8)) ^ hexdec(substr($b, $start, 8));
            $bits += substr_count(decbin($x), '1');
        }

        return $bits;
    }

    /** Picture, colour and fingerprint of the artwork's main (first) photo go on the artwork itself. */
    public function refreshArtwork(Artwork $artwork): void
    {
        $main = $artwork->fresh()->getFirstMedia('images');
        $hash = $main ? DB::table('image_fingerprints')->where('media_id', $main->id)->value('hash') : null;

        Artwork::whereKey($artwork->id)->update([
            'perceptual_hash' => $hash,
            'dominant_color' => $main?->getCustomProperty('color'),
            'color_family' => $main?->getCustomProperty('color_family'),
        ]);
    }

    /** A random file name for storage: the artist's own file name never shows in a URL. */
    public static function randomName(string $extension): string
    {
        return Str::lower(Str::random(24)) . '.' . $extension;
    }

    // ---------------------------------------------------------------------------------------------

    private function upright(GdImage $image, string $path): GdImage
    {
        $orientation = (int) (@exif_read_data($path)['Orientation'] ?? 1);
        if ($orientation < 2 || $orientation > 8) {
            return $image;
        }

        // EXIF orientations 2–8: mirror first where needed, then turn (imagerotate turns anticlockwise).
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, in_array($orientation, [4, 5], true) ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        }
        $degrees = match ($orientation) { 3 => 180, 5, 6, 7 => 270, 8 => 90, default => 0 };
        if ($degrees) {
            $rotated = imagerotate($image, $degrees, 0);
            imagedestroy($image);

            return $rotated;
        }

        return $image;
    }

    /** dHash: shrink to 9×8 grey, then one bit per pixel for "brighter than its right neighbour". */
    private function differenceHash(GdImage $image): string
    {
        $small = imagecreatetruecolor(9, 8);
        imagecopyresampled($small, $image, 0, 0, 0, 0, 9, 8, imagesx($image), imagesy($image));

        $bits = '';
        for ($y = 0; $y < 8; $y++) {
            for ($x = 0; $x < 8; $x++) {
                $bits .= $this->grey($small, $x, $y) > $this->grey($small, $x + 1, $y) ? '1' : '0';
            }
        }
        imagedestroy($small);

        return str_pad(base_convert(substr($bits, 0, 32), 2, 16), 8, '0', STR_PAD_LEFT)
            . str_pad(base_convert(substr($bits, 32), 2, 16), 8, '0', STR_PAD_LEFT);
    }

    private function grey(GdImage $image, int $x, int $y): float
    {
        $c = imagecolorat($image, $x, $y);

        return 0.299 * (($c >> 16) & 0xFF) + 0.587 * (($c >> 8) & 0xFF) + 0.114 * ($c & 0xFF);
    }

    /**
     * The most common colour, from a small copy, in coarse buckets. Near-white and near-black (paper, mount, background)
     * count less, so a painting on white paper gets its paint colour.
     *
     * @return array{0: string, 1: string} hex colour and family
     */
    private function mainColour(GdImage $image): array
    {
        $size = 64;
        $small = imagecreatetruecolor($size, $size);
        imagecopyresampled($small, $image, 0, 0, 0, 0, $size, $size, imagesx($image), imagesy($image));

        $pixels = [];
        $colourful = 0;
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                $c = imagecolorat($small, $x, $y);
                $pixel = [($c >> 16) & 0xFF, ($c >> 8) & 0xFF, $c & 0xFF];
                $pixels[] = $pixel;
                $colourful += self::isColourful(...$pixel) ? 1 : 0;
            }
        }
        imagedestroy($small);
        // Enough paint colour (15%+): the paper, mount and pencil lines don't count. Otherwise (a pencil
        // sketch, a black-and-white photo) the plain colours are the answer.
        $onlyColour = $colourful >= 0.15 * count($pixels);

        $buckets = [];
        foreach ($pixels as [$r, $g, $b]) {
            if ($onlyColour && !self::isColourful($r, $g, $b)) {
                continue;
            }
            $key = ($r >> 5) << 6 | ($g >> 5) << 3 | ($b >> 5);
            $light = max($r, $g, $b);
            $weight = ($light > 235 && min($r, $g, $b) > 220) || $light < 25 ? 0.25 : 1.0;
            // [weight, red sum, green sum, blue sum, pixels]
            $buckets[$key] ??= [0.0, 0, 0, 0, 0];
            $buckets[$key][0] += $weight;
            $buckets[$key][1] += $r;
            $buckets[$key][2] += $g;
            $buckets[$key][3] += $b;
            $buckets[$key][4]++;
        }

        uasort($buckets, fn ($a, $b) => $b[0] <=> $a[0]);
        [, $r, $g, $b, $n] = reset($buckets);
        [$r, $g, $b] = [intdiv($r, $n), intdiv($g, $n), intdiv($b, $n)];

        return [sprintf('#%02x%02x%02x', $r, $g, $b), self::family($r, $g, $b)];
    }

    private static function isColourful(int $r, int $g, int $b): bool
    {
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);

        return $max - $min >= 45 && $max >= 40 && $min <= 230;
    }

    /** Colour family names used by the colour filter. */
    public static function family(int $r, int $g, int $b): string
    {
        $max = max($r, $g, $b) / 255;
        $min = min($r, $g, $b) / 255;
        $light = ($max + $min) / 2;
        $sat = $max === $min ? 0 : ($light > 0.5 ? ($max - $min) / (2 - $max - $min) : ($max - $min) / ($max + $min));

        if ($light < 0.12) {
            return 'black';
        }
        if ($light > 0.9 && $sat < 0.5) {
            return 'white';
        }
        if ($sat < 0.15) {
            return 'grey';
        }

        $hue = self::hue($r, $g, $b);
        if ($hue < 15 || $hue >= 345) {
            return $light < 0.35 && $sat < 0.6 ? 'brown' : 'red';
        }
        if ($hue < 45) {
            return $light < 0.45 ? 'brown' : 'orange';
        }
        if ($hue < 70) {
            return $light < 0.35 ? 'brown' : 'yellow';
        }
        if ($hue < 170) {
            return 'green';
        }
        if ($hue < 255) {
            return 'blue';
        }
        if ($hue < 290) {
            return 'purple';
        }

        return 'pink';
    }

    private static function hue(int $r, int $g, int $b): float
    {
        [$r, $g, $b] = [$r / 255, $g / 255, $b / 255];
        $max = max($r, $g, $b);
        $d = $max - min($r, $g, $b);
        if ($d == 0) {
            return 0;
        }
        $h = match ($max) {
            $r => fmod(($g - $b) / $d, 6),
            $g => ($b - $r) / $d + 2,
            default => ($r - $g) / $d + 4,
        };

        return fmod($h * 60 + 360, 360);
    }

    private function bytes(string $value): int
    {
        $number = (int) $value;

        return match (strtolower(substr(trim($value), -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
