<?php

namespace App\Http\Controllers;

use App\Models\ArtistProfile;
use App\Models\CommissionRequest;
use App\Services\Checkout;
use App\Services\CommissionDesk;
use App\Support\Phone;
use Illuminate\Validation\Rule;
use Illuminate\Http\Request;

/** The customer's side of custom artworks (step 5.5). Every request is found through the signed-in customer. */
class CommissionController extends Controller
{
    public function create(Request $request, string $slug)
    {
        $artist = $this->artist($slug);

        return inertia('Commissions/Create', [
            'artist' => [
                'name' => $artist->display_name,
                'slug' => $artist->slug,
                'url' => route('artists.show', $artist->slug, false),
                'min_price' => $artist->commission_min_price,
                'note' => $artist->commission_note,
            ],
            'minBudget' => max(CommissionDesk::MIN_BUDGET, (int) $artist->commission_min_price),
            'maxBudget' => CommissionDesk::MAX_PRICE,
        ]);
    }

    public function store(Request $request, string $slug, CommissionDesk $desk)
    {
        $artist = $this->artist($slug);
        $data = $request->validate([
            'brief' => ['required', 'string', 'min:30', 'max:2000'],
            'size' => ['nullable', 'string', 'max:100'],
            'medium' => ['nullable', 'string', 'max:100'],
            'budget' => ['required', 'integer', 'min:' . CommissionDesk::MIN_BUDGET, 'max:' . CommissionDesk::MAX_PRICE],
            'wanted_by' => ['nullable', 'date_format:Y-m-d', 'after:' . now()->addDays(2)->toDateString(), 'before:' . now()->addYear()->toDateString()],
        ]);
        $desk->request($request->user(), $artist, $data);

        return redirect()->route('commissions.index')->with('success', __('Your request was sent to :artist.', ['artist' => $artist->display_name]));
    }

    public function index(Request $request)
    {
        $rows = CommissionRequest::where('user_id', $request->user()->id)->with(['artist:id,display_name,slug', 'artwork:id,slug,status,published_at', 'payments'])
            ->latest('id')->limit(50)->get();

        return inertia('Commissions/Index', [
            'numbers' => Checkout::paymentNumbers(),
            'depositPercent' => CommissionDesk::depositPercent(),
            'graceHours' => CommissionDesk::DEPOSIT_GRACE_HOURS,
            'requests' => $rows->map(fn (CommissionRequest $r) => [
                'id' => $r->id,
                'status' => $r->currentStatus(),
                'ordered' => $r->status === CommissionRequest::READY && $r->ordered(),
                'artist' => $r->artist?->display_name,
                'artist_url' => $r->artist ? route('artists.show', $r->artist->slug, false) : null,
                'brief' => $r->brief,
                'size' => $r->size,
                'medium' => $r->medium,
                'budget' => (int) $r->budget,
                'wanted_by' => $r->wanted_by?->toDateString(),
                'quote_price' => $r->quote_price !== null ? (float) $r->quote_price : null,
                'quote_days' => $r->quote_days,
                'quote_expires_at' => $r->quote_expires_at?->toIso8601String(),
                'artist_note' => $r->artist_note,
                'deposit' => $r->deposit_amount !== null ? [
                    'amount' => (float) $r->deposit_amount,
                    'due_by' => $r->deposit_due_by?->toIso8601String(),
                    'checking' => $r->payments->contains(fn ($p) => $p->status === \App\Enums\PaymentStatus::Initiated),
                    'paid_at' => $r->deposit_paid_at?->toIso8601String(),
                    'outcome' => $r->deposit_outcome,
                    'refund_reference' => $r->deposit_refund_reference,
                ] : null,
                'artwork_url' => $r->status === CommissionRequest::READY && $r->artwork ? $r->artwork->publicUrl(false) : null,
                'at' => $r->created_at->toIso8601String(),
            ]),
        ]);
    }

    public function accept(Request $request, CommissionRequest $commission, CommissionDesk $desk)
    {
        $desk->accept($commission, $request->user());

        return back()->with('success', $commission->fresh()->status === CommissionRequest::DEPOSIT
            ? __('Price accepted. Please pay the advance so the artist can start.') : __('Price accepted. The artist can start now.'));
    }

    /** The customer sent the advance by bKash or Nagad; the team checks it. */
    public function advance(Request $request, CommissionRequest $commission, CommissionDesk $desk)
    {
        $request->merge([
            'transaction_id' => strtoupper(preg_replace('/\s+/', '', (string) $request->input('transaction_id'))) ?: null,
            'sender_number' => Phone::normalize($request->input('sender_number')) ?? $request->input('sender_number'),
        ]);
        $data = $request->validate([
            'method' => ['required', Rule::in(array_keys(array_filter(Checkout::paymentNumbers())))],
            'transaction_id' => ['required', 'regex:/^[A-Z0-9]{8,20}$/', Rule::unique('payments', 'transaction_id')],
            'sender_number' => ['required', 'regex:' . Phone::PATTERN],
        ]);
        $desk->payDeposit($commission, $request->user(), $data['method'], $data['sender_number'], $data['transaction_id']);

        return back()->with('success', __('Thank you. We will check your advance and tell you by email.'));
    }

    public function cancel(Request $request, CommissionRequest $commission, CommissionDesk $desk)
    {
        $desk->cancel($commission, $request->user());

        return back()->with('success', __('Request cancelled.'));
    }

    private function artist(string $slug): ArtistProfile
    {
        $artist = ArtistProfile::where('slug', $slug)->firstOrFail();
        abort_unless($artist->isApproved() && $artist->accepts_commissions, 404);

        return $artist;
    }
}
