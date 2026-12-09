<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\Support\PathGenerator\PathGeneratorFactory;

/**
 * 3D models of sculptures and crafts (step 2.4).
 *
 * Only GLB (binary glTF) is taken: everything is inside one file. A glTF can point at other files or web
 * addresses, which a viewer would then fetch; a GLB that does the same is refused. The file is read as data
 * (never run), its structure checked byte by byte, and the public copy is written again with the maker's
 * program name, author notes and other extras removed. The artist's own file stays private.
 */
class ArtworkModels
{
    public const MAX_MB = 30;
    private const MAGIC = 0x46546C67;      // "glTF"
    private const CHUNK_JSON = 0x4E4F534A; // "JSON"
    private const CHUNK_BIN = 0x004E4942;  // "BIN\0"
    private const MAX_JSON_BYTES = 8 * 1024 * 1024;

    /**
     * Checks a GLB file and writes a cleaned copy next to it.
     *
     * @return string path of the cleaned copy (a temporary file the caller removes)
     *
     * @throws InvalidModel with a message for the uploader
     */
    public function clean(string $path): string
    {
        $bad = fn () => new InvalidModel(__('This is not a 3D model we can show. Export it as a GLB file (binary glTF).'));
        $handle = @fopen($path, 'rb');
        // From the open file itself, not the (possibly stale) cached size.
        $size = $handle ? (fstat($handle)['size'] ?? 0) : 0;
        if ($size < 20 || !$handle) {
            throw $bad();
        }

        try {
            $header = unpack('Vmagic/Vversion/Vlength', (string) fread($handle, 12));
            if (!$header || $header['magic'] !== self::MAGIC || $header['version'] !== 2 || $header['length'] !== $size) {
                throw $bad();
            }

            $chunks = [];
            $offset = 12;
            while ($offset < $size) {
                $head = unpack('Vlength/Vtype', (string) fread($handle, 8));
                if (!$head || $head['length'] % 4 !== 0 || $offset + 8 + $head['length'] > $size) {
                    throw $bad();
                }
                $chunks[] = ['type' => $head['type'], 'length' => $head['length'], 'start' => $offset + 8];
                $offset += 8 + $head['length'];
                fseek($handle, $offset);
            }

            // One JSON chunk first, then at most one binary chunk (the GLB rules).
            if (!$chunks || $chunks[0]['type'] !== self::CHUNK_JSON || count($chunks) > 2
                || (isset($chunks[1]) && $chunks[1]['type'] !== self::CHUNK_BIN) || $chunks[0]['length'] > self::MAX_JSON_BYTES) {
                throw $bad();
            }

            fseek($handle, $chunks[0]['start']);
            $json = json_decode(rtrim((string) fread($handle, $chunks[0]['length']), " \0"), false, 64);
            if (!is_object($json) || !isset($json->asset->version) || !str_starts_with((string) $json->asset->version, '2.')) {
                throw $bad();
            }

            // Nothing may point outside the file (other files, web addresses).
            foreach (['buffers', 'images'] as $list) {
                foreach ((array) ($json->{$list} ?? []) as $entry) {
                    if (isset($entry->uri) && !str_starts_with((string) $entry->uri, 'data:')) {
                        throw new InvalidModel(__('This 3D model uses separate texture or data files. Export it as one GLB file with everything inside.'));
                    }
                }
            }
            if (empty($json->meshes)) {
                throw new InvalidModel(__('This 3D model has no shape in it. Check the export and try again.'));
            }

            // The public copy: no program name, author or other notes from the maker's computer.
            $json->asset = (object) ['version' => '2.0', 'generator' => 'Borno Bilash'];
            unset($json->extras);
            $text = json_encode($json, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
            if ($text === false) {
                throw $bad();
            }
            $text .= str_repeat(' ', (4 - strlen($text) % 4) % 4);

            $out = tempnam(sys_get_temp_dir(), 'glb');
            $target = fopen($out, 'wb');
            $binary = $chunks[1] ?? null;
            $total = 12 + 8 + strlen($text) + ($binary ? 8 + $binary['length'] : 0);
            fwrite($target, pack('VVV', self::MAGIC, 2, $total));
            fwrite($target, pack('VV', strlen($text), self::CHUNK_JSON) . $text);
            if ($binary) {
                fwrite($target, pack('VV', $binary['length'], self::CHUNK_BIN));
                fseek($handle, $binary['start']);
                stream_copy_to_stream($handle, $target, $binary['length']);
            }
            fclose($target);

            return $out;
        } finally {
            fclose($handle);
        }
    }

    /** Puts the cleaned copy where the shop can load it, next to the media item's other public files. */
    public function publish(Media $media, string $cleaned): void
    {
        $name = Str::random(32) . '.glb';
        Storage::disk($media->conversions_disk ?: 'public')
            ->putFileAs(self::directory($media), new \Illuminate\Http\File($cleaned), $name);
        $media->setCustomProperty('model', $name)->save();
    }

    public static function url(?Media $media): ?string
    {
        $name = $media?->getCustomProperty('model');

        return $name ? Storage::disk($media->conversions_disk ?: 'public')->url(self::directory($media) . '/' . $name) : null;
    }

    /** Deletes the public copy of a model being removed (and its folder once empty). */
    public static function removeCopy(Media $media): void
    {
        $name = $media->getCustomProperty('model');
        if ($media->collection_name !== 'model_3d' || !is_string($name) || basename($name) !== $name) {
            return;
        }

        $disk = Storage::disk($media->conversions_disk ?: 'public');
        $directory = self::directory($media);
        $disk->delete("{$directory}/{$name}");
        foreach ([$directory, dirname($directory)] as $folder) {
            if ($folder !== '.' && $disk->exists($folder) && !$disk->allFiles($folder)) {
                $disk->deleteDirectory($folder);
            }
        }
    }

    private static function directory(Media $media): string
    {
        return rtrim(PathGeneratorFactory::create($media)->getPathForConversions($media), '/');
    }
}
