<?php

namespace App\Services;

use App\Models\Artwork;
use App\Models\User;
use App\Notifications\NewWorkFromArtist;
use Illuminate\Support\Facades\Notification;

/**
 * Following artists (step 5.3): when an artist's new work first goes on sale, followers who want emails hear
 * about it, once. Followers never see each other, and the artist only sees how many there are.
 */
class Followers
{
    /** Called after an approval. Only the first time the artwork reaches the shop; safe to call twice. */
    public static function announce(Artwork $artwork): void
    {
        $claimed = Artwork::whereKey($artwork->id)->whereNull('followers_told_at')->whereNull('reserved_for_user_id')->whereNotNull('published_at')
            ->update(['followers_told_at' => now()]);
        if ($claimed === 0) {
            return;
        }
        $artist = $artwork->artist;
        if (!$artist || !$artist->isApproved()) {
            return;
        }
        User::query()
            ->whereIn('id', fn ($q) => $q->select('user_id')->from('artist_follows')->where('artist_profile_id', $artist->id)->where('notify', true))
            ->whereKeyNot($artist->user_id)
            ->where('status', 'active')
            ->chunkById(200, fn ($users) => Notification::send($users, new NewWorkFromArtist($artwork)));
    }
}
