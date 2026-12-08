<?php

namespace App\Http\Middleware;

use App\Enums\ArtistStatus;
use App\Enums\Role;
use App\Models\ArtistProfile;
use Closure;
use Illuminate\Http\Request;

/**
 * Lets through only approved artists (status approved and the artist role).
 * Anyone else is sent to their application (which shows a suspension reason) or to the join page.
 */
class EnsureApprovedArtist
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        // Read fresh: a suspension takes effect on the very next request.
        $profile = $user ? ArtistProfile::where('user_id', $user->id)->first() : null;

        if ($profile?->status === ArtistStatus::Approved && $user->hasRole(Role::Artist->value)) {
            $request->attributes->set('artistProfile', $profile);

            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, 'Access denied.');
        }

        return $profile
            ? redirect()->route('artist.apply.status')
            : redirect()->route('artist.join');
    }
}
