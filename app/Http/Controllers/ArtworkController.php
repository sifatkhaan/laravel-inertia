<?php

namespace App\Http\Controllers;

use App\Http\Resources\ArtworkResource;
use App\Models\Artwork;

class ArtworkController extends Controller
{
    public function show(int $artwork)
    {
        $artwork = Artwork::published()
            ->with(['category', 'materials', 'artist.user', 'mainVariant'])
            ->findOrFail($artwork);

        return inertia('ItemShow', ['item' => ArtworkResource::make($artwork)->resolve()]);
    }
}
