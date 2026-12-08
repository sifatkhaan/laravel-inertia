<?php

namespace App\Http\Controllers\Artist;

use App\Http\Controllers\Controller;
use App\Models\ArtistProfile;
use App\Services\ArtistAgreement;
use Illuminate\Http\Request;

/** Approved artists read and accept the Artist Agreement again after it changes (step 1.7). */
class AgreementController extends Controller
{
    public function show(Request $request, ArtistAgreement $agreement)
    {
        /** @var ArtistProfile $artist */
        $artist = $request->attributes->get('artistProfile');

        return inertia('ArtistPanel/Agreement', [
            'agreement' => ['title' => $agreement->title(), 'html' => $agreement->html()],
            'accepted' => $agreement->isAcceptedBy($artist),
        ]);
    }

    public function store(Request $request, ArtistAgreement $agreement)
    {
        /** @var ArtistProfile $artist */
        $artist = $request->attributes->get('artistProfile');
        if ($agreement->isAcceptedBy($artist)) {
            return redirect()->route('artist.dashboard');
        }

        $validated = $request->validate([
            'accepted' => ['accepted'],
            'signed_name' => ['required', 'string', 'min:3', 'max:100'],
        ], [
            'accepted.accepted' => __('Please tick the box to accept the agreement.'),
        ]);
        // The exact text, its version, time, IP and language are kept, as at sign-up.
        $agreement->accept($request->user(), $artist, trim($validated['signed_name']), $request);

        return redirect()->route('artist.dashboard')->with('success', __('Thank you. You have accepted the new agreement.'));
    }
}
