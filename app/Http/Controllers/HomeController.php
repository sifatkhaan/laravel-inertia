<?php

namespace App\Http\Controllers;

use App\Http\Resources\ArtworkResource;
use App\Models\Artwork;

class HomeController extends Controller
{
    public function __invoke()
    {
        $artworks = Artwork::published()
            ->with(['mainVariant', 'media', 'artist.media', 'artist.user.media'])
            ->latest('published_at')
            ->limit(9)
            ->get();

        return inertia('Home', [
            // The newest artwork with a large image leads the page; the rest fill the grid.
            'hero' => ($hero = $artworks->first(fn ($a) => $a->imageUrl('large')))
                ? (new ArtworkResource($hero))->withImageSize('large')->resolve()
                : null,
            'artworks' => ArtworkResource::collection($artworks->reject(fn ($a) => $a->is($hero))->take(8)->values())->resolve(),
        ]);
    }
}
