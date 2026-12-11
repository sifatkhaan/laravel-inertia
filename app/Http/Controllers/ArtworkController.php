<?php

namespace App\Http\Controllers;

use App\Http\Resources\ArtworkResource;
use App\Models\Artwork;
use App\Models\Review;
use App\Support\Seo;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The product page (step 2.7): the artwork with every photo, video, 360° view and 3D model, the artist's card
 * with a follow button, published reviews, more by the same artist and similar work by others.
 * Only published work by an approved artist opens; anything else is "not found".
 */
class ArtworkController extends Controller
{
    private const MORE_BY_ARTIST = 4;

    private const SIMILAR = 4;

    private const REVIEWS = 10;

    private const QUESTIONS = 20;

    /** Rough delivery time inside Bangladesh after the artwork is sent (days). */
    public const DELIVERY_DAYS = [2, 5];

    /** Session list of recently opened artworks, for the cart page (step 3.1). */
    public const RECENT_KEY = 'recently_viewed';

    public const LIST_WITH = ['mainVariant', 'media', 'artist.media', 'artist.user.media'];

    /** Old /items/{id} links: a permanent move to the slug address. Unpublished work stays "not found". */
    public function legacy(int $artwork)
    {
        $slug = Artwork::published()->whereKey($artwork)->value('slug');
        abort_unless($slug, 404);

        return redirect()->route('artworks.show', $slug, 301);
    }

    public function show(Request $request, string $slug)
    {
        $user = $request->user();
        // A custom piece (step 5.5) opens only for the customer it was made for.
        $artwork = Artwork::publishedFor($user?->id)
            ->with(['category.parent', 'materials', 'tags', 'artist.media', 'artist.user.media', 'mainVariant', 'media'])
            ->where('slug', $slug)->firstOrFail();
        $artist = $artwork->artist;

        $this->countView($request, $artwork);
        $this->remember($request, $artwork);

        $more = Artwork::published()->with(self::LIST_WITH)
            ->where('artist_profile_id', $artwork->artist_profile_id)->whereKeyNot($artwork->id)
            ->latest('published_at')->limit(self::MORE_BY_ARTIST)->get();

        return inertia('ItemShow', [
            'item' => ArtworkResource::make($artwork)->withImageSize('large')->resolve(),
            'artistCard' => [
                'name' => $artist->display_name,
                'slug' => $artist->slug,
                'url' => route('artists.show', $artist->slug, false),
                'photo' => $artist->publicPhotoUrl() ?? $artist->user?->avatarUrl(),
                'district' => \App\Support\Bangladesh::districtName($artist->district),
                'rating' => (float) $artist->rating_avg,
                'followers' => (int) $artist->followers_count,
                'artworks' => Artwork::published()->where('artist_profile_id', $artist->id)->count(),
                'following' => $user ? DB::table('artist_follows')->where('artist_profile_id', $artist->id)->where('user_id', $user->id)->exists() : false,
                'is_self' => $user?->id === $artist->user_id,
            ],
            'delivery' => self::DELIVERY_DAYS,
            // The original and any prints (step 5.5).
            'editions' => \App\Services\Editions::choices($artwork),
            'madeForYou' => $artwork->isReserved(),
            // Talking and dealing on the platform (step 3.9).
            'deal' => $this->deal($artwork, $user),
            'reviews' => $this->reviews($artwork),
            'questions' => $this->questions($artwork, $user),
            'moreByArtist' => ArtworkResource::collection($more)->resolve(),
            'similar' => ArtworkResource::collection($this->similar($artwork))->resolve(),
        ])->withViewData('seo', Seo::artwork($artwork));
    }

    /** What this visitor can do besides buying: message the artist, make an offer, ask to see it. */
    private function deal(Artwork $artwork, ?\App\Models\User $user): array
    {
        $variant = $artwork->mainVariant;
        $canOffer = $variant && $variant->is_active && $variant->stock > 0 && $artwork->artist?->isApproved();
        $offer = $user && $variant ? \App\Models\Offer::where('user_id', $user->id)->where('artwork_variant_id', $variant->id)
            ->whereIn('status', \App\Models\Offer::OPEN)->where('expires_at', '>', now())->latest('id')->first() : null;
        // After the artist's final price, this customer can't offer again on this piece.
        $bargained = $user && $variant && \App\Models\Offer::where('user_id', $user->id)->where('artwork_variant_id', $variant->id)->whereNotNull('countered_at')->exists();

        return [
            'can_message' => (bool) $artwork->artist?->isApproved(),
            'min_offer' => $canOffer && !$bargained ? \App\Services\OfferDesk::minFor((float) $variant->price) : null,
            'offer' => $offer ? ['id' => $offer->id, 'status' => $offer->status, 'amount' => $offer->agreedPrice(),
                'counter_amount' => $offer->counter_amount !== null ? (float) $offer->counter_amount : null, 'expires_at' => $offer->expires_at->toIso8601String()] : null,
            'conversation_id' => $user ? \App\Models\Conversation::where('user_id', $user->id)->where('artist_profile_id', $artwork->artist_profile_id)->value('id') : null,
            'viewing' => $user ? \App\Models\ViewingAppointment::where('user_id', $user->id)->where('artwork_id', $artwork->id)
                ->whereIn('status', ['requested', 'confirmed'])->latest('id')->value('status') : null,
        ];
    }

    /** Published reviews; the buyer's name is shortened ("Nila R.") so nobody's full name is shown. */
    private function reviews(Artwork $artwork): array
    {
        return $artwork->reviews()->where('status', 'approved')->with(['user:id,name', 'media'])->latest()->limit(self::REVIEWS)->get()
            ->map(fn (Review $review) => [
                'id' => $review->id,
                'name' => self::shortName($review->user?->name),
                'rating' => (int) $review->rating,
                'title' => $review->title,
                'body' => $review->body,
                'verified' => $review->isVerifiedPurchase(),
                'reply' => $review->artist_reply,
                'photos' => $review->photoUrls(),
                'at' => $review->created_at?->toIso8601String(),
            ])->all();
    }

    /**
     * Questions about this artwork (step 5.1): the answered ones for everybody, and the visitor's own questions
     * still waiting for the artist. Askers' names are shortened.
     */
    private function questions(Artwork $artwork, ?\App\Models\User $user): array
    {
        $row = fn (\App\Models\ArtworkQuestion $q) => [
            'id' => $q->id,
            'name' => self::shortName($q->user?->name),
            'question' => $q->question,
            'answer' => $q->status === \App\Models\ArtworkQuestion::PUBLISHED ? $q->answer : null,
            'at' => $q->created_at?->toIso8601String(),
        ];

        return [
            'answered' => $artwork->questions()->where('status', \App\Models\ArtworkQuestion::PUBLISHED)->with('user:id,name')
                ->latest('answered_at')->limit(self::QUESTIONS)->get()->map($row)->all(),
            'mine' => $user ? $artwork->questions()->where('user_id', $user->id)->where('status', \App\Models\ArtworkQuestion::PENDING)
                ->with('user:id,name')->latest('id')->get()->map($row)->all() : [],
            'can_ask' => (bool) $artwork->artist?->isApproved() && (int) $artwork->artist?->user_id !== (int) $user?->id,
        ];
    }

    public static function shortName(?string $name): string
    {
        $parts = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY);
        if (!$parts) {
            return __('A buyer');
        }

        return count($parts) > 1 ? $parts[0] . ' ' . Str::upper(mb_substr(end($parts), 0, 1)) . '.' : $parts[0];
    }

    /**
     * Work by other artists that is most like this one: same collection, kind, style, subject, medium or colour.
     * Picked from the newest 60 candidates, so the page stays quick however big the shop grows.
     */
    private function similar(Artwork $artwork): Collection
    {
        $family = $artwork->category ? ($artwork->category->parent ?? $artwork->category)->familyIds() : [];
        $tagIds = $artwork->tags->pluck('id')->all();
        $materialIds = $artwork->materials->pluck('id')->all();

        $candidates = Artwork::published()->with([...self::LIST_WITH, 'tags:id', 'materials:id'])
            ->where('artist_profile_id', '!=', $artwork->artist_profile_id)
            ->where(fn ($q) => $q->whereIn('category_id', $family ?: [0])->orWhere('kind', $artwork->kind)
                ->when($tagIds, fn ($q) => $q->orWhereHas('tags', fn ($t) => $t->whereIn('tags.id', $tagIds))))
            ->latest('published_at')->limit(60)->get();

        return $candidates->map(fn (Artwork $other) => [$other, ($other->category_id === $artwork->category_id ? 3 : 0)
                + (in_array($other->category_id, $family, true) ? 2 : 0)
                + ($other->kind === $artwork->kind ? 1 : 0)
                + 2 * count(array_intersect($tagIds, $other->tags->pluck('id')->all()))
                + count(array_intersect($materialIds, $other->materials->pluck('id')->all()))
                + ($artwork->color_family && $other->color_family === $artwork->color_family ? 1 : 0)])
            ->sortByDesc(fn ($pair) => $pair[1])->take(self::SIMILAR)->map(fn ($pair) => $pair[0])->values();
    }

    /**
     * One view per visitor session and artwork (for "most popular"); the artist looking at their own work
     * doesn't count. The counter is raised in the database without touching the artwork's other fields.
     */
    /** Keeps the last 20 artworks this visitor opened (ids only, in their own session). */
    private function remember(Request $request, Artwork $artwork): void
    {
        if (!$request->hasSession()) {
            return;
        }
        $recent = array_values(array_diff($request->session()->get(self::RECENT_KEY, []), [$artwork->id]));
        $request->session()->put(self::RECENT_KEY, array_slice([...$recent, $artwork->id], -20));
    }

    private function countView(Request $request, Artwork $artwork): void
    {
        if ($request->user()?->id === $artwork->artist?->user_id || !$request->hasSession()) {
            return;
        }
        $seen = $request->session()->get('viewed_artworks', []);
        if (in_array($artwork->id, $seen, true)) {
            return;
        }
        $request->session()->put('viewed_artworks', array_slice([...$seen, $artwork->id], -200));
        DB::table('artworks')->where('id', $artwork->id)->increment('views_count');
    }
}
