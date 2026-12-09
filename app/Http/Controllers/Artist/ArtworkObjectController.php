<?php

namespace App\Http\Controllers\Artist;

use App\Http\Controllers\Controller;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Services\ArtworkImages;
use App\Services\ArtworkModels;
use App\Services\InvalidModel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * 3D model and 360° photos for sculptures and crafts (step 2.4). Like photos and videos, they can be
 * changed only before review or when the team asks for changes, and only by the artwork's own artist.
 */
class ArtworkObjectController extends Controller
{
    public function uploadModel(Request $request, int $artwork, ArtworkModels $models): RedirectResponse
    {
        $artist = $this->artist($request);
        $this->assertObject($this->find($artist, $artwork));

        $request->validate([
            'model' => ['required', 'file', 'max:' . ArtworkModels::MAX_MB * 1024, function (string $attribute, $file, $fail) {
                if (strtolower($file->getClientOriginalExtension()) !== 'glb') {
                    $fail(__('This is not a 3D model we can show. Export it as a GLB file (binary glTF).'));
                }
            }],
        ], ['model.max' => __('The 3D model is too big. Keep it under :mb MB.', ['mb' => ArtworkModels::MAX_MB])]);

        try {
            $cleaned = $models->clean($request->file('model')->getRealPath());
        } catch (InvalidModel $e) {
            return back()->withErrors(['model' => $e->getMessage()]);
        }

        try {
            DB::transaction(function () use ($artist, $artwork, $request, $models, $cleaned) {
                $locked = $this->lock($artist, $artwork);
                // The artist's own file stays private; it replaces any earlier model.
                $media = $locked->addMedia($request->file('model'))
                    ->usingFileName(ArtworkImages::randomName('glb'))
                    ->usingName('model')
                    ->toMediaCollection('model_3d');
                $models->publish($media, $cleaned);
                $locked->forceFill(['has_3d' => true])->save();
            });
        } finally {
            @unlink($cleaned);
        }

        return back()->with('success', __('3D model added.'));
    }

    public function removeModel(Request $request, int $artwork): RedirectResponse
    {
        $artist = $this->artist($request);
        $this->find($artist, $artwork);

        DB::transaction(function () use ($artist, $artwork) {
            $locked = $this->lock($artist, $artwork);
            $locked->clearMediaCollection('model_3d');
            $locked->forceFill(['has_3d' => false])->save();
        });

        return back();
    }

    /** One 360° photo per request, cleaned like any photo (upright, no GPS or other metadata). */
    public function uploadSpin(Request $request, int $artwork, ArtworkImages $images): RedirectResponse
    {
        $artist = $this->artist($request);
        $this->assertObject($this->find($artist, $artwork));

        $request->validate([
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:' . Artwork::MAX_IMAGE_KB],
        ], ['file.max' => __('The photo is too big. Use one smaller than :mb MB.', ['mb' => Artwork::MAX_IMAGE_KB / 1024])]);

        try {
            $photo = $images->prepare($request->file('file'));
        } catch (\RuntimeException) {
            return back()->withErrors(['spin' => __('This file is not a photo we can read. Use a JPG, PNG or WebP picture.')]);
        }

        try {
            if (min($photo['width'], $photo['height']) < Artwork::SPIN_MIN_SIDE) {
                return back()->withErrors(['spin' => __('This photo is too small. The shorter side must be at least :px pixels.', ['px' => Artwork::SPIN_MIN_SIDE])]);
            }

            $error = DB::transaction(function () use ($artist, $artwork, $photo) {
                $locked = $this->lock($artist, $artwork);
                $frames = $locked->getMedia('spin_360');
                if ($frames->count() >= Artwork::SPIN_MAX) {
                    return __('The 360° view takes up to :max photos.', ['max' => Artwork::SPIN_MAX]);
                }
                // All frames must be the same shape, or the turning picture jumps.
                $first = $frames->first();
                if ($first) {
                    $ratio = $photo['width'] / $photo['height'];
                    $firstRatio = $first->getCustomProperty('width', 1) / max(1, $first->getCustomProperty('height', 1));
                    if (abs($ratio - $firstRatio) / $firstRatio > 0.03) {
                        return __('All 360° photos must be the same shape. Take them from the same spot, without zooming or turning the phone.');
                    }
                }

                $locked->addMedia($photo['path'])
                    ->usingFileName(ArtworkImages::randomName($photo['extension']))
                    ->usingName('spin')
                    ->withCustomProperties(['width' => $photo['width'], 'height' => $photo['height']])
                    ->toMediaCollection('spin_360');

                return null;
            });
        } finally {
            if (is_file($photo['path'])) {
                @unlink($photo['path']);
            }
        }

        return $error ? back()->withErrors(['spin' => $error]) : back();
    }

    public function removeSpin(Request $request, int $artwork, int $media): RedirectResponse
    {
        $artist = $this->artist($request);
        $this->find($artist, $artwork);

        DB::transaction(function () use ($artist, $artwork, $media) {
            $frame = $this->lock($artist, $artwork)->getMedia('spin_360')->firstWhere('id', $media);
            abort_unless($frame instanceof Media, 404);
            $frame->delete();
        });

        return back();
    }

    public function clearSpin(Request $request, int $artwork): RedirectResponse
    {
        $artist = $this->artist($request);
        $this->find($artist, $artwork);

        DB::transaction(fn () => $this->lock($artist, $artwork)->clearMediaCollection('spin_360'));

        return back();
    }

    // ---------------------------------------------------------------------------------------------

    private function assertObject(Artwork $artwork): void
    {
        abort_unless($artwork->isObject(), 403, __('3D models and 360° views are for sculptures and crafts.'));
    }

    /** Locked and checked again inside the transaction: the status may have changed meanwhile. */
    private function lock(ArtistProfile $artist, int $id): Artwork
    {
        $artwork = Artwork::query()->where('artist_profile_id', $artist->id)->whereKey($id)->lockForUpdate()->firstOrFail();
        abort_unless($artwork->isEditableByArtist(), 403,
            __('This can be changed only before review, or when our team asks for changes.'));

        return $artwork;
    }

    private function find(ArtistProfile $artist, int $id): Artwork
    {
        return Artwork::query()->where('artist_profile_id', $artist->id)->findOrFail($id);
    }

    private function artist(Request $request): ArtistProfile
    {
        return $request->attributes->get('artistProfile');
    }
}
