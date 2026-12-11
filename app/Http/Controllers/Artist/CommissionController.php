<?php

namespace App\Http\Controllers\Artist;

use App\Enums\ArtworkStatus;
use App\Http\Controllers\Controller;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\CommissionRequest;
use App\Services\CommissionDesk;
use Illuminate\Http\Request;

/**
 * The artist's side of custom artworks (step 5.5): whether they take them, and each request. The customer's
 * name is shortened and no contact details are shown; they talk through the platform's messages.
 */
class CommissionController extends Controller
{
    public function index(Request $request)
    {
        $artist = $this->artist($request);
        $rows = CommissionRequest::where('artist_profile_id', $artist->id)->with(['user:id,name', 'artwork:id,title,status'])
            ->orderByRaw("case when status in ('requested','making') then 0 when status in ('quoted','ready') then 1 else 2 end")->latest('id')->limit(50)->get();

        return inertia('ArtistPanel/Commissions', [
            'settings' => [
                'accepts' => (bool) $artist->accepts_commissions,
                'min_price' => $artist->commission_min_price,
                'note' => $artist->commission_note ?? '',
            ],
            'limits' => ['min' => CommissionDesk::MIN_BUDGET, 'max' => CommissionDesk::MAX_PRICE, 'days' => CommissionDesk::MAX_DAYS, 'quoteDays' => CommissionDesk::QUOTE_DAYS],
            // New artworks that can be linked as the finished piece.
            'drafts' => Artwork::where('artist_profile_id', $artist->id)->whereIn('status', [ArtworkStatus::Draft, ArtworkStatus::ChangesRequested])
                ->whereNull('reserved_for_user_id')->whereNull('published_at')->latest('id')->limit(30)->get(['id', 'title'])
                ->map(fn (Artwork $a) => ['id' => $a->id, 'title' => $a->title]),
            'requests' => $rows->map(fn (CommissionRequest $r) => [
                'id' => $r->id,
                'status' => $r->currentStatus(),
                'ordered' => $r->status === CommissionRequest::READY && $r->ordered(),
                'customer' => self::shortName($r->user?->name),
                'brief' => $r->brief,
                'size' => $r->size,
                'medium' => $r->medium,
                'budget' => (int) $r->budget,
                'wanted_by' => $r->wanted_by?->toDateString(),
                'quote_price' => $r->quote_price !== null ? (float) $r->quote_price : null,
                'quote_days' => $r->quote_days,
                'artist_note' => $r->artist_note,
                'artwork' => $r->artwork ? ['id' => $r->artwork->id, 'title' => $r->artwork->title, 'status' => $r->artwork->status->value] : null,
                'at' => $r->created_at->toIso8601String(),
            ]),
        ]);
    }

    public function settings(Request $request)
    {
        $artist = $this->artist($request);
        $data = $request->validate([
            'accepts' => ['required', 'boolean'],
            'min_price' => ['nullable', 'integer', 'min:' . CommissionDesk::MIN_BUDGET, 'max:' . CommissionDesk::MAX_PRICE],
            'note' => ['nullable', 'string', 'max:300', 'not_regex:/(https?:\/\/|www\.|@)/i'],
        ]);
        ArtistProfile::whereKey($artist->id)->update([
            'accepts_commissions' => $data['accepts'],
            'commission_min_price' => $data['min_price'] ?? null,
            'commission_note' => isset($data['note']) ? strip_tags($data['note']) : null,
        ]);

        return back()->with('success', __('Saved.'));
    }

    public function quote(Request $request, CommissionRequest $commission, CommissionDesk $desk)
    {
        $data = $request->validate([
            'price' => ['required', 'integer', 'min:' . CommissionDesk::MIN_BUDGET, 'max:' . CommissionDesk::MAX_PRICE],
            'days' => ['required', 'integer', 'min:1', 'max:' . CommissionDesk::MAX_DAYS],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $desk->quote($commission, $request->user(), $data['price'], $data['days'], $data['note'] ?? null);

        return back()->with('success', __('Price sent to the customer.'));
    }

    public function decline(Request $request, CommissionRequest $commission, CommissionDesk $desk)
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $desk->decline($commission, $request->user(), $data['note'] ?? null);

        return back()->with('success', __('Request declined.'));
    }

    public function attach(Request $request, CommissionRequest $commission, CommissionDesk $desk)
    {
        $data = $request->validate(['artwork_id' => ['required', 'integer']]);
        $desk->attach($commission, $request->user(), (int) $data['artwork_id']);

        return back()->with('success', __('Linked. Now send the artwork for review; the customer is told once it is approved.'));
    }

    public function withdraw(Request $request, CommissionRequest $commission, CommissionDesk $desk)
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $desk->withdraw($commission, $request->user(), $data['note'] ?? null);

        return back()->with('success', __('Request cancelled.'));
    }

    /** "Nila R." */
    public static function shortName(?string $name): string
    {
        $parts = preg_split('/\s+/', trim((string) $name)) ?: [];
        $first = $parts[0] ?? '';
        $last = count($parts) > 1 ? mb_substr(end($parts), 0, 1) . '.' : '';

        return trim("{$first} {$last}") ?: __('Customer');
    }

    private function artist(Request $request): ArtistProfile
    {
        return $request->attributes->get('artistProfile');
    }
}
