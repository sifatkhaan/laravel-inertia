<?php

namespace App\Http\Controllers;

use App\Models\Artwork;
use App\Models\ViewingAppointment;
use App\Notifications\DealUpdate;
use App\Services\Viewings;
use App\Support\Seo;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Viewing appointments (step 3.9): the customer's list (/viewings) and the artist's (/artist/viewings). */
class ViewingController extends Controller
{
    public function __construct(private Viewings $viewings) {}

    public function index(Request $request)
    {
        $list = ViewingAppointment::where('user_id', $request->user()->id)->with(['artwork.media', 'artist'])->latest('id')->paginate(20);

        return inertia('Account/Viewings', ['viewings' => $list->through(fn ($v) => $this->row($v, false))])
            ->withViewData('seo', Seo::make(['title' => __('My viewings'), 'noindex' => true]));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'artwork_id' => ['required', 'integer'],
            'preferred_at' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $this->viewings->request($request->user(), Artwork::findOrFail($data['artwork_id']), Carbon::parse($data['preferred_at'], config('app.local_timezone'))->setTimezone(config('app.timezone')), $data['note'] ?? null);

        return back()->with('success', __('Request sent. The artist will confirm a time and place; we will email you.'));
    }

    public function cancel(Request $request, ViewingAppointment $viewing)
    {
        $this->viewings->cancel($viewing, $request->user());

        return back()->with('success', __('Viewing cancelled.'));
    }

    public function artistIndex(Request $request)
    {
        $artistId = $request->attributes->get('artistProfile')->id;
        $list = ViewingAppointment::where('artist_profile_id', $artistId)->with(['artwork.media', 'user:id,name'])
            ->orderByRaw("CASE WHEN status = 'requested' THEN 0 ELSE 1 END")->latest('id')->paginate(20);

        return inertia('ArtistPanel/Viewings', ['viewings' => $list->through(fn ($v) => $this->row($v, true))]);
    }

    public function confirm(Request $request, ViewingAppointment $viewing)
    {
        $data = $request->validate([
            'scheduled_at' => ['required', 'date'],
            'place' => ['required', 'string', 'min:5', 'max:300'],
        ]);
        $this->viewings->confirm($viewing, $request->user(), Carbon::parse($data['scheduled_at'], config('app.local_timezone'))->setTimezone(config('app.timezone')), $data['place']);

        return back()->with('success', __('Viewing confirmed. The customer has been told.'));
    }

    public function decline(Request $request, ViewingAppointment $viewing)
    {
        $data = $request->validate(['reply' => ['nullable', 'string', 'max:500']]);
        $this->viewings->decline($viewing, $request->user(), $data['reply'] ?? null);

        return back()->with('success', __('Request declined.'));
    }

    private function row(ViewingAppointment $v, bool $forArtist): array
    {
        $confirmed = $v->status === ViewingAppointment::CONFIRMED;

        return [
            'id' => $v->id,
            'status' => $v->status,
            'preferred_at' => $v->preferred_at->toIso8601String(),
            'scheduled_at' => $v->scheduled_at?->toIso8601String(),
            // The customer sees the place only once it's confirmed.
            'place' => $forArtist || $confirmed ? $v->place : null,
            'note' => $v->note,
            'reply' => $v->reply,
            'past' => ($v->scheduled_at ?? $v->preferred_at)->isPast(),
            'artwork' => $v->artwork ? [
                'title' => $v->artwork->translated('title'),
                'url' => $v->artwork->publicUrl(false),
                'image_url' => $v->artwork->imageUrl('thumb'),
            ] : null,
            'who' => $forArtist ? DealUpdate::shortName($v->user?->name) : $v->artist?->display_name,
        ];
    }
}
