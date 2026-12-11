<?php

namespace App\Services;

use App\Enums\ArtworkStatus;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\CommissionRequest;
use App\Models\OrderItem;
use App\Models\User;
use App\Notifications\CommissionUpdate;
use App\Support\ContactMask;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Custom artworks (step 5.5). A customer asks; the artist sends a price and the days it needs, or says no; the
 * customer accepts. The artist adds the finished piece as a new artwork and links it: it goes through the usual
 * review, and once approved it is on sale to that customer only, at the agreed price, through the normal
 * checkout (payment, delivery, returns and the artist's ledger all work as for any order).
 *
 * Every change locks the request and re-checks its state, so two taps can't both win. Contact details typed in
 * the text are hidden, as in messages.
 */
class CommissionDesk
{
    public const MIN_BUDGET = 500;

    public const MAX_PRICE = 1000000;

    public const MAX_OPEN = 3;

    public const QUOTE_DAYS = 7;

    public const MAX_DAYS = 180;

    /**
     * @param  array{brief: string, size?: ?string, medium?: ?string, budget: int, wanted_by?: ?string}  $data
     */
    public function request(User $customer, ArtistProfile $artist, array $data): CommissionRequest
    {
        if (!$artist->isApproved() || !$artist->accepts_commissions) {
            throw ValidationException::withMessages(['brief' => __('This artist is not taking custom requests right now.')]);
        }
        if ((int) $artist->user_id === (int) $customer->id) {
            throw ValidationException::withMessages(['brief' => __('You can\'t send a request to yourself.')]);
        }
        if ($artist->commission_min_price && $data['budget'] < $artist->commission_min_price) {
            throw ValidationException::withMessages(['budget' => __(':artist takes custom work from :price.', ['artist' => $artist->display_name, 'price' => \App\Support\LocalNumber::taka($artist->commission_min_price)])]);
        }

        $request = DB::transaction(function () use ($customer, $artist, $data) {
            User::whereKey($customer->id)->lockForUpdate()->first();
            $open = CommissionRequest::where('user_id', $customer->id)->whereIn('status', CommissionRequest::OPEN);
            if ((clone $open)->where('artist_profile_id', $artist->id)->exists()) {
                throw ValidationException::withMessages(['brief' => __('You already have a request open with this artist.')]);
            }
            if ((clone $open)->count() >= self::MAX_OPEN) {
                throw ValidationException::withMessages(['brief' => __('You can have up to :count custom requests open at a time.', ['count' => self::MAX_OPEN])]);
            }

            return CommissionRequest::create([
                'user_id' => $customer->id,
                'artist_profile_id' => $artist->id,
                'brief' => $this->clean($data['brief'], $customer),
                'size' => $this->clean($data['size'] ?? null, $customer),
                'medium' => $this->clean($data['medium'] ?? null, $customer),
                'budget' => $data['budget'],
                'wanted_by' => $data['wanted_by'] ?? null,
            ]);
        });
        $artist->user?->notify(new CommissionUpdate($request, CommissionUpdate::REQUESTED, true));

        return $request;
    }

    public function quote(CommissionRequest $request, User $artistUser, int $price, int $days, ?string $note): void
    {
        $r = $this->asArtist($request, $artistUser, [CommissionRequest::REQUESTED], function (CommissionRequest $r) use ($price, $days, $note, $artistUser) {
            $r->forceFill([
                'status' => CommissionRequest::QUOTED, 'quote_price' => $price, 'quote_days' => $days,
                'artist_note' => $this->clean($note, $artistUser), 'quote_expires_at' => now()->addDays(self::QUOTE_DAYS), 'responded_at' => now(),
            ])->save();
        });
        $r->user?->notify(new CommissionUpdate($r, CommissionUpdate::QUOTED));
    }

    public function decline(CommissionRequest $request, User $artistUser, ?string $note): void
    {
        $r = $this->asArtist($request, $artistUser, [CommissionRequest::REQUESTED, CommissionRequest::QUOTED], function (CommissionRequest $r) use ($note, $artistUser) {
            $r->forceFill(['status' => CommissionRequest::DECLINED, 'artist_note' => $this->clean($note, $artistUser), 'responded_at' => now(), 'closed_at' => now()])->save();
        });
        $r->user?->notify(new CommissionUpdate($r, CommissionUpdate::DECLINED));
    }

    public function accept(CommissionRequest $request, User $customer): void
    {
        $r = $this->asCustomer($request, $customer, function (CommissionRequest $r) {
            if ($r->currentStatus() !== CommissionRequest::QUOTED) {
                throw ValidationException::withMessages(['request' => $r->currentStatus() === CommissionRequest::EXPIRED
                    ? __('This price has run out. Ask the artist again.') : __('This request has changed. Please reload the page.')]);
            }
            $r->forceFill(['status' => CommissionRequest::MAKING, 'accepted_at' => now()])->save();
        });
        $r->artist?->user?->notify(new CommissionUpdate($r, CommissionUpdate::ACCEPTED, true));
    }

    /**
     * The customer stops the request. A finished piece not yet bought goes back to the artist and into the shop.
     */
    public function cancel(CommissionRequest $request, User $customer): void
    {
        $r = $this->asCustomer($request, $customer, function (CommissionRequest $r) {
            if (!in_array($r->status, CommissionRequest::OPEN, true) || $r->ordered()) {
                throw ValidationException::withMessages(['request' => __('This request can\'t be cancelled now.')]);
            }
            $this->release($r);
            $r->forceFill(['status' => CommissionRequest::CANCELLED, 'closed_at' => now()])->save();
        });
        $r->artist?->user?->notify(new CommissionUpdate($r, CommissionUpdate::CANCELLED, true));
    }

    /** The artist stops a request they had agreed to (before it is bought). */
    public function withdraw(CommissionRequest $request, User $artistUser, ?string $note): void
    {
        $r = $this->asArtist($request, $artistUser, [CommissionRequest::MAKING, CommissionRequest::READY], function (CommissionRequest $r) use ($note, $artistUser) {
            if ($r->ordered()) {
                throw ValidationException::withMessages(['request' => __('This piece has been ordered; handle it from your orders.')]);
            }
            $this->release($r);
            $r->forceFill(['status' => CommissionRequest::CANCELLED, 'artist_note' => $this->clean($note, $artistUser), 'closed_at' => now()])->save();
        });
        $r->user?->notify(new CommissionUpdate($r, CommissionUpdate::CANCELLED));
    }

    /**
     * Links the finished piece: one of the artist's own new artworks (a draft, or one the team asked to change),
     * never one that is on sale or was ever ordered. It is kept for the customer at the agreed price; the artist
     * then sends it for review as usual.
     */
    public function attach(CommissionRequest $request, User $artistUser, int $artworkId): void
    {
        $this->asArtist($request, $artistUser, [CommissionRequest::MAKING], function (CommissionRequest $r) use ($artworkId) {
            if ($r->artwork_id) {
                throw ValidationException::withMessages(['artwork_id' => __('An artwork is already linked to this request.')]);
            }
            $artwork = Artwork::where('artist_profile_id', $r->artist_profile_id)->lockForUpdate()->find($artworkId);
            if (!$artwork || !in_array($artwork->status, [ArtworkStatus::Draft, ArtworkStatus::ChangesRequested], true)
                || $artwork->reserved_for_user_id || $artwork->published_at
                || OrderItem::whereHas('variant', fn ($q) => $q->where('artwork_id', $artwork->id))->exists()) {
                throw ValidationException::withMessages(['artwork_id' => __('Choose a new artwork that is not on sale yet.')]);
            }
            $artwork->forceFill(['reserved_for_user_id' => $r->user_id])->save();
            // The agreed price, as the only way to buy it: no prints of a piece made for one person.
            $artwork->variants()->where('type', 'print')->update(['is_active' => false]);
            $original = $artwork->variants()->where('type', 'original')->first()
                ?? $artwork->variants()->make(['type' => 'original', 'label' => 'Original', 'stock' => 1]);
            $original->fill(['price' => $r->quote_price, 'compare_at_price' => null, 'stock' => 1, 'is_active' => true])->save();
            $r->forceFill(['artwork_id' => $artwork->id])->save();
        });
    }

    /** Called when the team approves an artwork: a linked custom piece is now ready for its customer. */
    public static function approved(Artwork $artwork): void
    {
        $r = DB::transaction(function () use ($artwork) {
            $r = CommissionRequest::where('artwork_id', $artwork->id)->where('status', CommissionRequest::MAKING)->lockForUpdate()->first();
            $r?->forceFill(['status' => CommissionRequest::READY, 'ready_at' => now()])->save();

            return $r;
        });
        $r?->user?->notify(new CommissionUpdate($r, CommissionUpdate::READY));
    }

    /** The finished piece, if any, stops being kept for the customer and goes on sale to everyone. */
    private function release(CommissionRequest $r): void
    {
        if (!$r->artwork_id) {
            return;
        }
        $artwork = Artwork::whereKey($r->artwork_id)->lockForUpdate()->first();
        if ($artwork?->reserved_for_user_id) {
            $artwork->forceFill(['reserved_for_user_id' => null])->save();
            if ($artwork->published_at) {
                DB::afterCommit(fn () => Followers::announce($artwork->fresh()));
            }
        }
    }

    private function asArtist(CommissionRequest $request, User $artistUser, array $from, callable $change): CommissionRequest
    {
        abort_unless($request->artist && (int) $request->artist->user_id === (int) $artistUser->id, 404);

        return DB::transaction(function () use ($request, $from, $change) {
            $r = CommissionRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if (!in_array($r->currentStatus(), $from, true)) {
                throw ValidationException::withMessages(['request' => __('This request has changed. Please reload the page.')]);
            }
            $change($r);

            return $r;
        });
    }

    private function asCustomer(CommissionRequest $request, User $customer, callable $change): CommissionRequest
    {
        abort_unless((int) $request->user_id === (int) $customer->id, 404);

        return DB::transaction(function () use ($request, $change) {
            $r = CommissionRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            $change($r);

            return $r;
        });
    }

    /** Plain text with phone numbers, emails and links hidden; a hidden contact counts against the writer. */
    private function clean(?string $text, User $writer): ?string
    {
        $text = trim(strip_tags((string) $text));
        if ($text === '') {
            return null;
        }
        $clean = ContactMask::apply($text);
        if ($clean['flagged']) {
            User::whereKey($writer->id)->increment('contact_flags');
        }

        return $clean['text'];
    }
}
