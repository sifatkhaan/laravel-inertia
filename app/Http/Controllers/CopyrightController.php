<?php

namespace App\Http\Controllers;

use App\Models\Artwork;
use App\Services\CopyrightDesk;
use Illuminate\Http\Request;

/** "This is my work": the copyright report form, open to anyone (step 5.2). */
class CopyrightController extends Controller
{
    public function create(Request $request, string $slug)
    {
        $artwork = Artwork::published()->with('artist')->where('slug', $slug)->firstOrFail();
        $user = $request->user();

        return inertia('CopyrightReport', [
            'artwork' => [
                'id' => $artwork->id,
                'title' => $artwork->translated('title'),
                'artist' => $artwork->artist?->display_name,
                'url' => $artwork->publicUrl(false),
                'image_url' => $artwork->imageUrl('thumb'),
            ],
            'prefill' => ['name' => $user?->name ?? '', 'email' => $user?->email ?? ''],
            'sent' => (bool) $request->session()->get('copyright_sent'),
        ]);
    }

    public function store(Request $request, CopyrightDesk $desk, int $artwork)
    {
        $artwork = Artwork::published()->findOrFail($artwork);
        // A hidden field people never see: bots fill it in. They get the same answer, and nothing is saved.
        if (filled($request->input('website'))) {
            return back()->with('copyright_sent', true);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['required', 'string', 'email:rfc', 'max:150'],
            'claim' => ['required', 'string', 'min:30', 'max:3000'],
            'evidence_url' => ['nullable', 'string', 'max:500', 'url:http,https'],
            'confirm' => ['accepted'],
        ], [
            'claim.min' => __('Please explain a little more (at least 30 letters): where is your original, and when did you make it?'),
            'confirm.accepted' => __('Please confirm that what you wrote is true.'),
        ]);
        $desk->report($artwork, $request->user(), $data['name'], $data['email'], $data['claim'], $data['evidence_url'] ?? null);

        return back()->with('copyright_sent', true);
    }
}
