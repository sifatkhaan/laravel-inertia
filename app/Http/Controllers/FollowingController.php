<?php

namespace App\Http\Controllers;

use App\Enums\ArtistStatus;
use App\Http\Resources\ArtworkResource;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The artists someone follows, their newest work, and whether new work is emailed (step 5.3). */
class FollowingController extends Controller
{
    private const NEW_WORK = 24;

    public function index(Request $request)
    {
        $user = $request->user();
        $follows = DB::table('artist_follows')->where('user_id', $user->id)->get()->keyBy('artist_profile_id');
        $artists = ArtistProfile::whereIn('id', $follows->keys())->where('status', ArtistStatus::Approved)
            ->with('media', 'user.media')->orderBy('display_name')->get();
        $artworks = Artwork::published()->with(ArtworkController::LIST_WITH)
            ->whereIn('artist_profile_id', $artists->pluck('id'))->latest('published_at')->limit(self::NEW_WORK)->get();

        return inertia('Account/Following', [
            'artists' => $artists->map(fn (ArtistProfile $a) => [
                'name' => $a->display_name,
                'slug' => $a->slug,
                'url' => route('artists.show', $a->slug, false),
                'photo' => $a->publicPhotoUrl() ?? $a->user?->avatarUrl(),
                'district' => \App\Support\Bangladesh::districtName($a->district),
                'emails' => (bool) $follows[$a->id]->notify,
                'since' => \Illuminate\Support\Carbon::parse($follows[$a->id]->created_at)->toIso8601String(),
            ])->values(),
            'artworks' => ArtworkResource::collection($artworks)->resolve(),
        ]);
    }

    /** New-work emails on or off for one artist. */
    public function emails(Request $request, string $slug)
    {
        $data = $request->validate(['on' => ['required', 'boolean']]);
        $artist = ArtistProfile::where('slug', $slug)->firstOrFail();
        $changed = DB::table('artist_follows')->where('user_id', $request->user()->id)->where('artist_profile_id', $artist->id)
            ->update(['notify' => (bool) $data['on'], 'updated_at' => now()]);
        abort_if($changed === 0 && !DB::table('artist_follows')->where('user_id', $request->user()->id)->where('artist_profile_id', $artist->id)->exists(), 404);

        return back()->with('success', $data['on'] ? __('We will email you about new work by :name.', ['name' => $artist->display_name])
            : __('No more emails about new work by :name.', ['name' => $artist->display_name]));
    }
}
