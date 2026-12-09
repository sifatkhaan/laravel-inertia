<?php

namespace App\Http\Controllers\Artist;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessArtworkVideo;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Services\ArtworkImages;
use App\Services\ArtworkVideos;
use App\Services\InvalidVideo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Up to three videos per artwork, one of each kind: the artwork itself, the making of it, and its packaging
 * (step 2.3). A new video of a kind replaces the old one, and the same file can't be added twice. Sent in 5 MB pieces so a big phone video survives a weak
 * connection: if the upload breaks, it carries on from the last piece the server has.
 *
 * Every upload belongs to one artist and one artwork; an artist has at most one upload open at a time (a new
 * one cancels the old), so half-sent files can't pile up. Pieces are kept in storage/app/uploads (private) and
 * deleted after a day if never finished (uploads:prune).
 */
class ArtworkVideoController extends Controller
{
    public const CHUNK_BYTES = 5 * 1024 * 1024;
    private const TTL_HOURS = 24;

    /** Opens an upload: the browser says how big the file is, the server says how big each piece must be. */
    public function start(Request $request, int $artwork): JsonResponse
    {
        $artist = $this->artist($request);
        $artwork = $this->find($artist, $artwork);
        $this->assertEditable($artwork);

        $validated = $request->validate([
            'size' => ['required', 'integer', 'min:1', 'max:' . ArtworkVideos::MAX_MB * 1024 * 1024],
            'extension' => ['required', 'string', Rule::in(ArtworkVideos::EXTENSIONS)],
            'kind' => ['required', 'string', Rule::in(ArtworkVideos::KINDS)],
        ], [
            'size.max' => __('The video is too big. Use one smaller than :mb MB.', ['mb' => ArtworkVideos::MAX_MB]),
            'extension.in' => __('Use an MP4 or MOV video.'),
        ]);

        // One open upload per artist: drop the one before (and its pieces).
        $previous = Cache::pull($this->artistKey($artist));
        if ($previous) {
            $this->discard($previous);
        }

        $token = Str::random(40);
        $directory = storage_path('app/uploads');
        if (!is_dir($directory)) {
            mkdir($directory, 0700, true);
        }
        touch($this->partPath($token));

        Cache::put($this->uploadKey($token), [
            'artist' => $artist->id,
            'artwork' => $artwork->id,
            'size' => (int) $validated['size'],
            'extension' => $validated['extension'],
            'kind' => $validated['kind'],
            'received' => 0,
        ], now()->addHours(self::TTL_HOURS));
        Cache::put($this->artistKey($artist), $token, now()->addHours(self::TTL_HOURS));

        return response()->json(['upload' => $token, 'chunk' => self::CHUNK_BYTES, 'received' => 0]);
    }

    /** How much has arrived, so a broken upload can carry on. */
    public function show(Request $request, int $artwork, string $upload): JsonResponse
    {
        $state = $this->state($this->artist($request), $artwork, $upload);

        return response()->json(['received' => $state['received'], 'size' => $state['size']]);
    }

    /** One piece. It must start exactly where the last one ended and be exactly the agreed size. */
    public function chunk(Request $request, int $artwork, string $upload, ArtworkVideos $videos): JsonResponse
    {
        $artist = $this->artist($request);
        $this->state($artist, $artwork, $upload);

        $request->validate([
            'offset' => ['required', 'integer', 'min:0'],
            'chunk' => ['required', 'file', 'max:' . (self::CHUNK_BYTES / 1024 + 1)],
        ]);

        // Two pieces of the same upload never write at once.
        $lock = Cache::lock('video-upload-lock:' . $upload, 120);
        if (!$lock->get()) {
            return response()->json(['message' => __('Please wait, the last piece is still being saved.')], 409);
        }

        try {
            $state = $this->state($artist, $artwork, $upload);
            $offset = (int) $request->input('offset');
            $piece = $request->file('chunk');
            $expected = min(self::CHUNK_BYTES, $state['size'] - $state['received']);

            if ($offset !== $state['received']) {
                return response()->json(['message' => __('Upload out of step.'), 'received' => $state['received']], 409);
            }
            if ($piece->getSize() !== $expected) {
                return response()->json(['message' => __('A piece of the video arrived damaged. Please try again.')], 422);
            }

            $in = fopen($piece->getRealPath(), 'rb');
            $out = fopen($this->partPath($upload), 'ab');
            stream_copy_to_stream($in, $out);
            fclose($in);
            fclose($out);

            clearstatcache(true, $this->partPath($upload));
            $state['received'] = filesize($this->partPath($upload));
            if ($state['received'] !== $offset + $expected) {
                // Disk full or similar: start again rather than keep a damaged file.
                $this->forget($artist, $upload);

                return response()->json(['message' => __('The video could not be saved. Please try again.')], 500);
            }
            Cache::put($this->uploadKey($upload), $state, now()->addHours(self::TTL_HOURS));

            if ($state['received'] < $state['size']) {
                return response()->json(['received' => $state['received'], 'done' => false]);
            }

            return $this->finish($artist, $upload, $state, $videos);
        } finally {
            $lock->release();
        }
    }

    public function destroy(Request $request, int $artwork, int $media, ArtworkVideos $videos): RedirectResponse
    {
        $artist = $this->artist($request);
        $id = $this->find($artist, $artwork)->id;

        DB::transaction(function () use ($artist, $id, $media, $videos) {
            $artwork = $this->owned($artist)->whereKey($id)->lockForUpdate()->firstOrFail();
            $this->assertEditable($artwork);
            $item = $artwork->getMedia('video')->firstWhere('id', $media);
            abort_unless($item, 404);
            // The private original and the public copies go together.
            $item->delete();
            $videos->refreshArtwork($item);
        });

        return back()->with('success', __('Video removed.'));
    }

    // ---------------------------------------------------------------------------------------------

    /** All pieces are in: check it is a real video within the limits, then hand it to the queue. */
    private function finish(ArtistProfile $artist, string $upload, array $state, ArtworkVideos $videos): JsonResponse
    {
        $part = $this->partPath($upload);

        try {
            $videos->probe($part);
        } catch (InvalidVideo $e) {
            $this->forget($artist, $upload);

            return response()->json(['message' => $e->getMessage()], 422);
        }

        $hash = hash_file('sha256', $part);

        $error = DB::transaction(function () use ($artist, $state, $part, $videos, $hash) {
            $artwork = $this->owned($artist)->whereKey($state['artwork'])->lockForUpdate()->first();
            if (!$artwork || !$artwork->isEditableByArtist()) {
                return __('The video can be changed only before review, or when our team asks for changes.');
            }

            // The same file under another kind would only repeat itself.
            $existing = $artwork->getMedia('video');
            if ($existing->contains(fn (Media $item) => $item->getCustomProperty('sha256') === $hash && ArtworkVideos::kind($item) !== $state['kind'])) {
                return __('This video is already added. Each video should show something different.');
            }

            // A new video of a kind replaces the old one of that kind.
            $existing->filter(fn (Media $item) => ArtworkVideos::kind($item) === $state['kind'])->each->delete();

            // A random name: the phone's file name never shows anywhere.
            $media = $artwork->addMedia($part)
                ->usingFileName(ArtworkImages::randomName($state['extension']))
                ->usingName('video')
                ->withCustomProperties(['kind' => $state['kind'], 'sha256' => $hash])
                ->toMediaCollection('video');
            $videos->markProcessing($media);
            ProcessArtworkVideo::dispatch($media)->afterCommit();

            return null;
        });

        $this->forget($artist, $upload);

        return $error
            ? response()->json(['message' => $error], 422)
            : response()->json(['received' => $state['size'], 'done' => true]);
    }

    /** The upload's record, only for its own artist and artwork (anything else looks like it does not exist). */
    private function state(ArtistProfile $artist, int $artwork, string $upload): array
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{40}$/', $upload) === 1, 404);
        $state = Cache::get($this->uploadKey($upload));
        abort_unless(is_array($state) && $state['artist'] === $artist->id && $state['artwork'] === $artwork, 404);

        return $state;
    }

    private function forget(ArtistProfile $artist, string $upload): void
    {
        $this->discard($upload);
        if (Cache::get($this->artistKey($artist)) === $upload) {
            Cache::forget($this->artistKey($artist));
        }
    }

    private function discard(string $upload): void
    {
        Cache::forget($this->uploadKey($upload));
        if (preg_match('/^[A-Za-z0-9]{40}$/', $upload) === 1 && is_file($this->partPath($upload))) {
            @unlink($this->partPath($upload));
        }
    }

    private function partPath(string $upload): string
    {
        return storage_path("app/uploads/{$upload}.part");
    }

    private function uploadKey(string $upload): string
    {
        return 'video-upload:' . $upload;
    }

    private function artistKey(ArtistProfile $artist): string
    {
        return 'video-upload-artist:' . $artist->id;
    }

    private function assertEditable(Artwork $artwork): void
    {
        abort_unless($artwork->isEditableByArtist(), 403,
            __('The video can be changed only before review, or when our team asks for changes.'));
    }

    private function artist(Request $request): ArtistProfile
    {
        return $request->attributes->get('artistProfile');
    }

    private function owned(ArtistProfile $artist)
    {
        return Artwork::query()->where('artist_profile_id', $artist->id);
    }

    private function find(ArtistProfile $artist, int $id): Artwork
    {
        return $this->owned($artist)->findOrFail($id);
    }
}
