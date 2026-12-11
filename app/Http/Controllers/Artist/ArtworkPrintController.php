<?php

namespace App\Http\Controllers\Artist;

use App\Http\Controllers\Controller;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Services\Editions;
use Illuminate\Http\Request;

/**
 * The artist's prints of one of their artworks (step 5.5). Every query is scoped to the signed-in artist; a
 * print's picture is the artwork's own, so adding one needs no new review.
 */
class ArtworkPrintController extends Controller
{
    public function store(Request $request, int $artwork, Editions $editions)
    {
        $artwork = $this->artwork($request, $artwork);
        $editions->save($artwork, $this->validated($request));

        return back()->with('success', __('Print added.'));
    }

    public function update(Request $request, int $artwork, int $print, Editions $editions)
    {
        $artwork = $this->artwork($request, $artwork);
        $variant = ArtworkVariant::where('artwork_id', $artwork->id)->where('type', 'print')->findOrFail($print);
        $editions->save($artwork, $this->validated($request), $variant);

        return back()->with('success', __('Print saved.'));
    }

    private function artwork(Request $request, int $id): Artwork
    {
        /** @var ArtistProfile $artist */
        $artist = $request->attributes->get('artistProfile');

        return Artwork::where('artist_profile_id', $artist->id)->findOrFail($id);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'label' => ['required', 'string', 'min:3', 'max:60', 'not_regex:/(https?:\/\/|www\.|@)/i'],
            'price' => ['required', 'integer', 'min:' . Editions::MIN_PRICE, 'max:' . Editions::MAX_PRICE],
            'limited' => ['required', 'boolean'],
            'edition_size' => ['nullable', 'required_if:limited,true', 'prohibited_if:limited,false', 'integer', 'min:2', 'max:' . Editions::MAX_EDITION],
            'stock' => ['nullable', 'required_if:limited,false', 'integer', 'min:0', 'max:' . Editions::MAX_STOCK],
            'is_active' => ['required', 'boolean'],
        ]);
    }
}
