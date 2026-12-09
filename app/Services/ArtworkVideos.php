<?php

namespace App\Services;

use App\Models\Artwork;
use Illuminate\Http\File;
use Illuminate\Support\Facades\File as FileSystem;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\Support\PathGenerator\PathGeneratorFactory;

/**
 * Artwork videos (step 2.3). The artist's file stays private on the "originals" disk; the shop only
 * ever shows what FFmpeg makes from it:
 *  - a 720p H.264 MP4 with the see-through Borno Bilash mark and no metadata (phone GPS, model, dates),
 *  - a poster picture (WebP) taken from that copy, so it carries the mark too,
 *  - a 6-second silent preview clip for cards.
 *
 * FFmpeg reads untrusted files, so every run is locked down: the file is opened only as an MP4/MOV
 * (never as a playlist or other format that could point at other files or URLs), only local files may be
 * read, arguments go straight to the program (never through a shell), and each run has a time limit.
 */
class ArtworkVideos
{
    public const MAX_MB = 300;
    public const MAX_SECONDS = 180;
    public const MIN_SHORT_SIDE = 720;
    public const MAX_LONG_SIDE = 4096;
    public const TARGET_SHORT_SIDE = 720;
    public const PREVIEW_SECONDS = 6;
    public const PREVIEW_SHORT_SIDE = 360;
    public const EXTENSIONS = ['mp4', 'mov'];
    /** One video of each kind per artwork, shown in this order. */
    public const KINDS = ['artwork', 'making', 'packaging'];
    private const VIDEO_CODECS = ['h264', 'hevc', 'mpeg4', 'vp9', 'av1', 'prores', 'mjpeg'];

    public const PROCESSING = 'processing';
    public const READY = 'ready';
    public const FAILED = 'failed';

    /**
     * Checks a file really is a video we accept and returns what we need to know about it.
     *
     * @return array{duration: float, width: int, height: int, audio: bool}
     *
     * @throws InvalidVideo with a message for the uploader
     */
    public function probe(string $path): array
    {
        $result = Process::timeout(60)->run([
            $this->binary('ffprobe'), '-v', 'error', '-protocol_whitelist', 'file', '-f', 'mov',
            '-show_entries', 'format=duration:stream=codec_type,codec_name,width,height:stream_side_data=rotation',
            '-of', 'json', $path,
        ]);
        $data = $result->successful() ? json_decode($result->output(), true) : null;
        if (!is_array($data)) {
            throw new InvalidVideo(__('This file is not a video we can read. Use an MP4 or MOV video.'));
        }

        $streams = collect($data['streams'] ?? []);
        $video = $streams->first(fn ($s) => ($s['codec_type'] ?? '') === 'video' && in_array($s['codec_name'] ?? '', self::VIDEO_CODECS, true));
        $duration = (float) ($data['format']['duration'] ?? 0);
        if (!$video || $duration <= 0 || empty($video['width']) || empty($video['height'])) {
            throw new InvalidVideo(__('This file is not a video we can read. Use an MP4 or MOV video.'));
        }

        // Phones store upright videos sideways with a "rotate" note; FFmpeg turns them, so measure them turned.
        [$width, $height] = [(int) $video['width'], (int) $video['height']];
        $rotation = (int) abs((float) (collect($video['side_data_list'] ?? [])->pluck('rotation')->filter()->first() ?? 0));
        if ($rotation % 180 === 90) {
            [$width, $height] = [$height, $width];
        }

        if ($duration > self::MAX_SECONDS + 0.5) {
            throw new InvalidVideo(__('The video is too long. Keep it under :minutes minutes.', ['minutes' => self::MAX_SECONDS / 60]));
        }
        if (min($width, $height) < self::MIN_SHORT_SIDE) {
            throw new InvalidVideo(__('The video is too small. Record it in HD (720p) or better.'));
        }
        if (max($width, $height) > self::MAX_LONG_SIDE) {
            throw new InvalidVideo(__('The video is too large. Record it in 4K or smaller.'));
        }

        return [
            'duration' => $duration,
            'width' => $width,
            'height' => $height,
            'audio' => $streams->contains(fn ($s) => ($s['codec_type'] ?? '') === 'audio'),
        ];
    }

    /** Makes the public copies for one uploaded video and records the result on the media item. */
    public function process(Media $media): void
    {
        $work = storage_path('app/video-work/' . Str::random(24));
        mkdir($work, 0700, true);

        try {
            $info = $this->probe($media->getPath());
            $artwork = $media->model;
            $mark = app(Watermark::class)->pathFor($artwork instanceof Artwork ? $artwork->artist : null);

            [$width, $height] = self::fit($info['width'], $info['height'], self::TARGET_SHORT_SIDE);
            $markWidth = (int) (round($width * 0.6 / 2) * 2);
            $stem = Str::random(32);
            $files = ['file' => "{$stem}.mp4", 'poster' => "{$stem}-poster.webp", 'preview' => "{$stem}-preview.mp4"];

            // 1. The shop copy: turned upright, made 720p, the mark in the middle, sound kept, metadata dropped.
            $this->ffmpeg([
                '-protocol_whitelist', 'file', '-f', 'mov', '-i', $media->getPath(),
                '-protocol_whitelist', 'file', '-i', $mark,
                '-filter_complex', "[0:v]scale={$width}:{$height}:flags=lanczos,setsar=1[v];"
                    . "[1:v]scale={$markWidth}:-1,format=rgba,colorchannelmixer=aa=0.4[m];"
                    . '[v][m]overlay=(W-w)/2:(H-h)/2,format=yuv420p[out]',
                '-map', '[out]', '-map', '0:a:0?',
                '-c:v', 'libx264', '-preset', 'fast', '-crf', '24', '-profile:v', 'high', '-fpsmax', '30',
                '-c:a', 'aac', '-b:a', '128k', '-ac', '2',
                '-t', (string) self::MAX_SECONDS,
                '-map_metadata', '-1', '-map_chapters', '-1', '-movflags', '+faststart',
                "{$work}/{$files['file']}",
            ], 1200);

            $copy = "{$work}/{$files['file']}";

            // 2. Poster: a frame from the marked copy, a second in (or the middle of a very short clip).
            $this->ffmpeg([
                '-ss', (string) min(1.0, $info['duration'] / 2), '-protocol_whitelist', 'file', '-f', 'mov', '-i', $copy,
                '-frames:v', '1', '-c:v', 'libwebp', '-quality', '80', '-map_metadata', '-1',
                "{$work}/{$files['poster']}",
            ], 60);

            // 3. Preview: a few silent seconds from a third of the way in, small, for cards.
            [$previewWidth, $previewHeight] = self::fit($width, $height, self::PREVIEW_SHORT_SIDE);
            $start = $info['duration'] > self::PREVIEW_SECONDS * 2 ? round($info['duration'] * 0.3, 2) : 0;
            $this->ffmpeg([
                '-ss', (string) $start, '-t', (string) self::PREVIEW_SECONDS, '-protocol_whitelist', 'file', '-f', 'mov', '-i', $copy,
                '-an', '-vf', "scale={$previewWidth}:{$previewHeight}",
                '-c:v', 'libx264', '-preset', 'fast', '-crf', '28', '-pix_fmt', 'yuv420p',
                '-map_metadata', '-1', '-movflags', '+faststart',
                "{$work}/{$files['preview']}",
            ], 300);

            // The media item may have been removed while FFmpeg ran.
            $media = Media::find($media->id);
            if (!$media) {
                return;
            }

            // Next to the picture sizes, so the media library deletes them with the video.
            $disk = Storage::disk($media->conversions_disk ?: 'public');
            $directory = rtrim(PathGeneratorFactory::create($media)->getPathForConversions($media), '/');
            $old = $media->getCustomProperty('video', []);
            foreach ($files as $name) {
                $disk->putFileAs($directory, new File("{$work}/{$name}"), $name);
            }
            foreach (['file', 'poster', 'preview'] as $key) {
                if (!empty($old[$key]) && $old[$key] !== $files[$key]) {
                    $disk->delete("{$directory}/{$old[$key]}");
                }
            }

            $media->setCustomProperty('video', $files + [
                'status' => self::READY,
                'duration' => round(min($info['duration'], self::MAX_SECONDS), 1),
                'width' => $width,
                'height' => $height,
            ])->save();
            $this->refreshArtwork($media);
        } catch (InvalidVideo $e) {
            $this->markFailed($media, $e->getMessage());
        } finally {
            FileSystem::deleteDirectory($work);
        }
    }

    public function markProcessing(Media $media): void
    {
        $media->setCustomProperty('video', ['status' => self::PROCESSING]);
        $media->setCustomProperty('kind', self::kind($media))->save();
        $this->refreshArtwork($media);
    }

    public function markFailed(Media $media, ?string $reason = null): void
    {
        $media = Media::find($media->id);
        if (!$media) {
            return;
        }
        $media->setCustomProperty('video', ['status' => self::FAILED])->save();
        Log::warning('Artwork video could not be prepared', ['media_id' => $media->id, 'reason' => $reason]);
        $this->refreshArtwork($media);
    }

    public static function status(?Media $media): ?string
    {
        return $media ? ($media->getCustomProperty('video')['status'] ?? self::PROCESSING) : null;
    }

    /** @return array{url: string, poster: string, preview: string, duration: float}|null public addresses once ready */
    public static function urls(?Media $media): ?array
    {
        $video = $media?->getCustomProperty('video');
        if (($video['status'] ?? null) !== self::READY) {
            return null;
        }

        $disk = Storage::disk($media->conversions_disk ?: 'public');
        $directory = rtrim(PathGeneratorFactory::create($media)->getPathForConversions($media), '/');

        return [
            'url' => $disk->url("{$directory}/{$video['file']}"),
            'poster' => $disk->url("{$directory}/{$video['poster']}"),
            'preview' => $disk->url("{$directory}/{$video['preview']}"),
            'duration' => (float) $video['duration'],
        ];
    }

    /** Deletes the public copies of a video that is being removed (and its folder once empty). */
    public static function removeCopies(Media $media): void
    {
        $video = $media->getCustomProperty('video');
        if (!is_array($video) || $media->collection_name !== 'video') {
            return;
        }

        $disk = Storage::disk($media->conversions_disk ?: 'public');
        $directory = rtrim(PathGeneratorFactory::create($media)->getPathForConversions($media), '/');
        foreach (['file', 'poster', 'preview'] as $key) {
            if (!empty($video[$key]) && basename($video[$key]) === $video[$key]) {
                $disk->delete("{$directory}/{$video[$key]}");
            }
        }
        if ($disk->exists($directory) && !$disk->allFiles($directory)) {
            $disk->deleteDirectory($directory);
        }
        $parent = dirname($directory);
        if ($parent !== '.' && $disk->exists($parent) && !$disk->allFiles($parent)) {
            $disk->deleteDirectory($parent);
        }
    }

    /** "Has video" (used by the shop filter) is true once at least one shop copy exists. */
    public function refreshArtwork(Media $media): void
    {
        if ($media->model_type !== (new Artwork)->getMorphClass()) {
            return;
        }
        $ready = Media::where('model_type', $media->model_type)->where('model_id', $media->model_id)
            ->where('collection_name', 'video')->get()
            ->contains(fn (Media $item) => self::status($item) === self::READY);
        Artwork::whereKey($media->model_id)->update(['has_video' => $ready]);
    }

    /** The kind an artwork video was added as (older videos count as "the artwork"). */
    public static function kind(Media $media): string
    {
        $kind = $media->getCustomProperty('kind');

        return in_array($kind, self::KINDS, true) ? $kind : 'artwork';
    }

    /**
     * Ready videos of an artwork in the fixed order (artwork, making, packaging).
     *
     * @param  iterable<Media>  $media
     * @return list<array{kind: string, url: string, poster: string, preview: string, duration: float}>
     */
    public static function readyList(iterable $media): array
    {
        return collect($media)
            ->map(fn (Media $item) => ($urls = self::urls($item)) ? ['kind' => self::kind($item)] + $urls : null)
            ->filter()
            ->sortBy(fn (array $video) => array_search($video['kind'], self::KINDS, true))
            ->values()
            ->all();
    }

    /** Even width and height (H.264 needs them) with the shorter side at most $short; never made bigger. */
    private static function fit(int $width, int $height, int $short): array
    {
        $scale = min(1, $short / min($width, $height));

        return [(int) (round($width * $scale / 2) * 2), (int) (round($height * $scale / 2) * 2)];
    }

    private function ffmpeg(array $arguments, int $timeout): void
    {
        $result = Process::timeout($timeout)->run(array_merge(
            [$this->binary('ffmpeg'), '-nostdin', '-hide_banner', '-v', 'error', '-y'],
            $arguments,
        ));

        if (!$result->successful()) {
            // A file FFmpeg cannot decode is the uploader's problem; anything else is ours (retried by the queue).
            $error = Str::limit(trim($result->errorOutput()), 500);
            if (Str::contains($error, ['Invalid data', 'moov atom not found', 'Error while decoding', 'does not contain any stream'])) {
                throw new InvalidVideo(__('This file is not a video we can read. Use an MP4 or MOV video.'));
            }
            throw new RuntimeException('FFmpeg failed: ' . $error);
        }
    }

    private function binary(string $name): string
    {
        return (string) config("media-library.{$name}_path");
    }
}
