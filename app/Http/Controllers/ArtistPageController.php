<?php

namespace App\Http\Controllers;

use App\Enums\ArtistStatus;
use App\Http\Resources\ArtworkResource;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Support\Bangladesh;
use App\Support\Seo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Public artist page (step 1.6): /artists/{slug}. Only approved artists are shown; anyone else is a plain 404,
 * so the page never tells whether an application exists. No email, phone, payout details, website or social links:
 * buyers reach artists only through the platform (plan section 14.2). Admins still see the links when reviewing.
 */
class ArtistPageController extends Controller
{
    public function show(Request $request, string $slug)
    {
        $artist = $this->approved($slug);
        $user = $request->user();

        $artworks = Artwork::published()
            ->where('artist_profile_id', $artist->id)
            ->with(['mainVariant', 'media'])
            ->latest('published_at')
            ->paginate(12);

        return inertia('Artist/Show', [
            'artist' => [
                'id' => $artist->id,
                'name' => $artist->display_name,
                'slug' => $artist->slug,
                'photo' => $artist->publicPhotoUrl(),
                'cover' => $artist->coverUrl() ?? $artist->getFirstMedia('cover')?->getUrl(),
                'place' => collect([Bangladesh::districtName($artist->district), Bangladesh::divisionName($artist->division)])->filter()->join(', '),
                'bio' => $artist->bio,
                'story' => $artist->story,
                'rating' => (float) $artist->rating_avg,
                'ratings' => (int) $artist->rating_count,
                'followers' => (int) $artist->followers_count,
                'artworks' => $artworks->total(),
                'since' => ($artist->reviewed_at ?? $artist->created_at)?->toIso8601String(),
            ],
            // The artist's name is already on the page, so the cards don't repeat it.
            'artworks' => ArtworkResource::collection($artworks)->response()->getData(true),
            'following' => $user ? $artist->followers()->whereKey($user->id)->exists() : false,
            'isOwn' => $user?->id === $artist->user_id,
            // Custom artworks (step 5.5).
            'commissions' => $artist->accepts_commissions ? ['min_price' => $artist->commission_min_price, 'note' => $artist->commission_note] : null,
        ])->withViewData('seo', Seo::make([
            'title' => $artist->display_name,
            'description' => Seo::text($artist->bio) ?: __(':name: original art by artists from Bangladesh, delivered to your door.', ['name' => $artist->display_name]),
            'image' => $artist->publicPhotoUrl() ?? $artworks->first()?->imageUrl('large'),
            'url' => route('artists.show', $artist->slug),
            'type' => 'profile',
        ]));
    }

    public function follow(Request $request, string $slug)
    {
        $artist = $this->approved($slug);
        abort_if($artist->user_id === $request->user()->id, 422, __('You cannot follow yourself.'));

        $this->syncFollow($artist, $request->user()->id, true);

        return back();
    }

    public function unfollow(Request $request, string $slug)
    {
        $this->syncFollow($this->approved($slug), $request->user()->id, false);

        return back();
    }

    private function approved(string $slug): ArtistProfile
    {
        return ArtistProfile::where('slug', $slug)->where('status', ArtistStatus::Approved)->firstOrFail();
    }

    /** One row per follower (unique index); the count is recounted, so double clicks can't inflate it. */
    private function syncFollow(ArtistProfile $artist, int $userId, bool $follow): void
    {
        DB::transaction(function () use ($artist, $userId, $follow) {
            $locked = ArtistProfile::whereKey($artist->id)->lockForUpdate()->firstOrFail();
            if ($follow) {
                DB::table('artist_follows')->insertOrIgnore([
                    'user_id' => $userId, 'artist_profile_id' => $locked->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
            } else {
                DB::table('artist_follows')->where('user_id', $userId)->where('artist_profile_id', $locked->id)->delete();
            }
            // Counter only: not worth an activity-log entry for every follow.
            ArtistProfile::whereKey($locked->id)->update([
                'followers_count' => DB::table('artist_follows')->where('artist_profile_id', $locked->id)->count(),
            ]);
        });
    }
}
