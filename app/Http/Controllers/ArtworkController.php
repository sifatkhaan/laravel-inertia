<?php

namespace App\Http\Controllers;

use App\Http\Resources\ArtworkResource;
use App\Models\Artwork;

class ArtworkController extends Controller
{
    public function show(int $artwork)
    {
        $artwork = Artwork::published()
            ->with(['category', 'materials', 'artist.media', 'artist.user.media', 'mainVariant', 'media'])
            ->findOrFail($artwork);

        return inertia('ItemShow', ['item' => ArtworkResource::make($artwork)->withImageSize('large')->resolve()]);
    }
}
