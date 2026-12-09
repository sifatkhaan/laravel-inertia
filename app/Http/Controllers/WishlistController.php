<?php

namespace App\Http\Controllers;

use App\Http\Resources\ArtworkResource;
use App\Models\Artwork;
use Illuminate\Http\Request;

/** Saved artworks (step 3.1). Signed-in visitors only; each person sees only their own list. */
class WishlistController extends Controller
{
    public const MAX = 200;

    public function index(Request $request)
    {
        $artworks = $request->user()->wishlist()->with(ArtworkController::LIST_WITH)
            ->orderByPivot('created_at', 'desc')->paginate(24);
        // Saved work that left the shop stays on the list, marked, so the person knows what happened to it.
        $live = Artwork::published()->whereIn('id', $artworks->pluck('id'))->pluck('id')->all();

        return inertia('Wishlist', [
            'items' => ArtworkResource::collection($artworks)->response()->getData(true),
            'unavailable' => $artworks->pluck('id')->diff($live)->values(),
        ])->withViewData('seo', \App\Support\Seo::make(['title' => __('Saved artworks'), 'noindex' => true]));
    }

    public function store(Request $request, Artwork $artwork)
    {
        abort_unless(Artwork::published()->whereKey($artwork->id)->exists(), 404);
        $list = $request->user()->wishlist();
        if ($list->count() >= self::MAX) {
            return back()->withErrors(['wishlist' => __('Your saved list is full. Remove something first.')]);
        }
        $list->syncWithoutDetaching([$artwork->id]);

        return back()->with('success', __('Saved. Find it under Saved artworks.'));
    }

    public function destroy(Request $request, Artwork $artwork)
    {
        $request->user()->wishlist()->detach($artwork->id);

        return back()->with('success', __('Removed from your saved artworks.'));
    }
}
