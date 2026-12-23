<?php

namespace App\Services;

use App\Enums\ArtworkStatus;
use App\Enums\PaymentStatus;
use App\Enums\Permission;
use App\Enums\TransactionType;
use App\Models\ArtistTransaction;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Setting;
use App\Notifications\CommissionDepositForStaff;
use Illuminate\Support\Facades\Notification;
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
 * Advance (2026-12-11): when the customer accepts, they pay a part of the price (the team sets how much; 0 turns
 * it off) by bKash or Nagad, and the team checks it like an order payment. Only then does the artist start. At
 * checkout the advance comes off the price: its payment row moves onto the order, so refunds and reports see it.
 * If the artist stops, the advance goes back to the customer. If the customer stops within a day of paying it,
 * it goes back too; later, the artist keeps it (less our commission) for the work already done.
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

    /** Days the customer has to send the advance. */
    public const DEPOSIT_DAYS = 3;

    /** Hours after paying the advance in which the customer may still cancel for all of it back. */
    public const DEPOSIT_GRACE_HOURS = 24;

    /** Share of the agreed price paid in advance (%). 0 = no advance. */
    public static function depositPercent(): int
    {
        return max(0, min(50, (int) Setting::get('commission.deposit_percent', 10)));
    }

    public static function depositFor(float $price): float
    {
        return round($price * self::depositPercent() / 100);
    }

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
            $deposit = self::depositFor((float) $r->quote_price);
            $r->forceFill($deposit > 0
                ? ['status' => CommissionRequest::DEPOSIT, 'accepted_at' => now(), 'deposit_amount' => $deposit, 'deposit_due_by' => now()->addDays(self::DEPOSIT_DAYS)]
                : ['status' => CommissionRequest::MAKING, 'accepted_at' => now()])->save();
        });
        $r->artist?->user?->notify(new CommissionUpdate($r, $r->status === CommissionRequest::DEPOSIT ? CommissionUpdate::ACCEPTED_DEPOSIT : CommissionUpdate::ACCEPTED, true));
    }

    /** The customer tells us they sent the advance by bKash or Nagad. The team checks it before the artist starts. */
    public function payDeposit(CommissionRequest $request, User $customer, string $method, string $sender, string $transactionId): void
    {
        $r = $this->asCustomer($request, $customer, function (CommissionRequest $r) use ($method, $sender, $transactionId) {
            if ($r->currentStatus() !== CommissionRequest::DEPOSIT || $r->depositWaiting()) {
                throw ValidationException::withMessages(['request' => $r->currentStatus() === CommissionRequest::EXPIRED
                    ? __('The time to pay the advance has run out. Ask the artist again.') : __('This request has changed. Please reload the page.')]);
            }
            if (Payment::where('transaction_id', $transactionId)->exists()) {
                throw ValidationException::withMessages(['transaction_id' => __('This transaction ID has already been used.')]);
            }
            $r->payments()->create([
                'gateway' => $method, 'transaction_id' => $transactionId, 'sender_number' => $sender,
                'amount' => $r->deposit_amount, 'status' => PaymentStatus::Initiated,
            ]);
        });
        $staff = User::permission(Permission::VerifyPayments->value)->where('status', 'active')
            ->whereKeyNot($customer->id)->whereKeyNot((int) $r->artist?->user_id)->get();
        Notification::send($staff, new CommissionDepositForStaff($r));
    }

    /** The team found the advance in the statement: the artist can start. */
    public function verifyDeposit(CommissionRequest $request, User $staff, string $amountReceived): void
    {
        $r = $this->asStaff($request, $staff, function (CommissionRequest $r) use ($staff, $amountReceived) {
            $payment = $r->depositWaiting();
            if ($r->status !== CommissionRequest::DEPOSIT || !$payment) {
                throw ValidationException::withMessages(['request' => __('This request has changed. Please reload the page.')]);
            }
            if (bccomp(bcadd($amountReceived, '0', 2), bcadd((string) $payment->amount, '0', 2), 2) !== 0) {
                throw ValidationException::withMessages(['amount' => __('The amount received must be exactly :amount. If it is different, do not mark it paid.', ['amount' => number_format((float) $payment->amount, 2)])]);
            }
            $payment->update(['status' => PaymentStatus::Success, 'verified_by' => $staff->id, 'verified_at' => now(), 'paid_at' => now()]);
            $r->forceFill(['status' => CommissionRequest::MAKING, 'deposit_paid_at' => now()])->save();
        });
        $r->artist?->user?->notify(new CommissionUpdate($r, CommissionUpdate::ACCEPTED, true));
        $r->user?->notify(new CommissionUpdate($r, CommissionUpdate::DEPOSIT_RECEIVED));
    }

    /** The team could not find the advance: the customer may send it again (2 more days). */
    public function rejectDeposit(CommissionRequest $request, User $staff, string $reason): void
    {
        $r = $this->asStaff($request, $staff, function (CommissionRequest $r) use ($staff) {
            $payment = $r->depositWaiting();
            if ($r->status !== CommissionRequest::DEPOSIT || !$payment) {
                throw ValidationException::withMessages(['request' => __('This request has changed. Please reload the page.')]);
            }
            $payment->update(['status' => PaymentStatus::Failed, 'verified_by' => $staff->id, 'verified_at' => now()]);
            $r->forceFill(['deposit_due_by' => now()->addDays(2)])->save();
        });
        activity('security')->performedOn($r)->causedBy($staff)->event('deposit-rejected')->withProperties(['reason' => $reason])->log('Advance not found');
        $r->user?->notify(new CommissionUpdate($r, CommissionUpdate::DEPOSIT_NOT_FOUND, false, $reason));
    }

    /** The team sent an advance back to the customer and records the transaction ID. */
    public function refundDeposit(CommissionRequest $request, User $staff, string $reference): void
    {
        $r = $this->asStaff($request, $staff, function (CommissionRequest $r) use ($reference) {
            if ($r->deposit_outcome !== CommissionRequest::DEPOSIT_REFUND_DUE) {
                throw ValidationException::withMessages(['request' => __('This request has changed. Please reload the page.')]);
            }
            $r->payments()->where('status', PaymentStatus::Success->value)->update(['status' => PaymentStatus::Refunded->value]);
            $r->forceFill(['deposit_outcome' => CommissionRequest::DEPOSIT_REFUNDED, 'deposit_refund_reference' => $reference, 'deposit_settled_at' => now()])->save();
        });
        activity('security')->performedOn($r)->causedBy($staff)->event('deposit-refunded')
            ->withProperties(['amount' => (float) $r->deposit_amount, 'reference' => $reference])->log('Advance refunded');
        $r->user?->notify(new CommissionUpdate($r, CommissionUpdate::DEPOSIT_REFUNDED));
    }

    /**
     * At checkout (inside its transaction): advances paid for these artworks come off the price. Their payment rows
     * move onto the order. Returns the total taken off.
     */
    public static function applyDeposits(Order $order, User $customer, array $artworkIds): float
    {
        $requests = CommissionRequest::where('user_id', $customer->id)->whereIn('artwork_id', $artworkIds)
            ->where('status', CommissionRequest::READY)->whereNotNull('deposit_paid_at')->whereNull('deposit_outcome')
            ->lockForUpdate()->get();
        $total = 0.0;
        foreach ($requests as $r) {
            $payment = $r->payments()->where('status', PaymentStatus::Success->value)->lockForUpdate()->first();
            if (!$payment) {
                continue;
            }
            $payment->forceFill(['payable_type' => $order->getMorphClass(), 'payable_id' => $order->id])->save();
            $r->forceFill(['deposit_outcome' => CommissionRequest::DEPOSIT_APPLIED, 'deposit_settled_at' => now()])->save();
            $total += (float) $payment->amount;
        }

        return round($total, 2);
    }

    /**
     * An order that was never paid is cancelled: the advance goes back to its request, so it still counts when the
     * customer orders the piece again (or is settled by the usual rules if they give up on it).
     */
    public static function returnDeposits(Order $order): void
    {
        if ((float) $order->deposit_total <= 0) {
            return;
        }
        $artworks = \App\Models\ArtworkVariant::whereIn('id', $order->items()->select('artwork_variant_id'))->pluck('artwork_id');
        $requests = CommissionRequest::where('user_id', $order->user_id)->whereIn('artwork_id', $artworks)
            ->where('deposit_outcome', CommissionRequest::DEPOSIT_APPLIED)->lockForUpdate()->get();
        foreach ($requests as $r) {
            $payment = $order->payments()->where('status', PaymentStatus::Success->value)->where('amount', $r->deposit_amount)
                ->where('created_at', '<=', $order->placed_at)->lockForUpdate()->oldest('id')->first();
            if ($payment) {
                $payment->forceFill(['payable_type' => $r->getMorphClass(), 'payable_id' => $r->id])->save();
                $r->forceFill(['deposit_outcome' => null, 'deposit_settled_at' => null])->save();
            }
        }
    }

    /** Advances paid for artworks in a cart, to show at checkout before placing. */
    public static function depositsFor(User $customer, array $artworkIds): float
    {
        return round((float) CommissionRequest::where('user_id', $customer->id)->whereIn('artwork_id', $artworkIds)
            ->where('status', CommissionRequest::READY)->whereNotNull('deposit_paid_at')->whereNull('deposit_outcome')
            ->sum('deposit_amount'), 2);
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
            if ($r->status === CommissionRequest::DEPOSIT && $r->depositWaiting()) {
                throw ValidationException::withMessages(['request' => __('Your advance is being checked. You can cancel once it is checked.')]);
            }
            $this->release($r);
            $this->settleDeposit($r, keep: $r->deposit_paid_at?->lt(now()->subHours(self::DEPOSIT_GRACE_HOURS)) ?? false);
            $r->forceFill(['status' => CommissionRequest::CANCELLED, 'closed_at' => now()])->save();
        });
        $r->artist?->user?->notify(new CommissionUpdate($r, CommissionUpdate::CANCELLED, true));
    }

    /** The artist stops a request they had agreed to (before it is bought). */
    public function withdraw(CommissionRequest $request, User $artistUser, ?string $note): void
    {
        $r = $this->asArtist($request, $artistUser, [CommissionRequest::DEPOSIT, CommissionRequest::MAKING, CommissionRequest::READY], function (CommissionRequest $r) use ($note, $artistUser) {
            if ($r->ordered()) {
                throw ValidationException::withMessages(['request' => __('This piece has been ordered; handle it from your orders.')]);
            }
            if ($r->status === CommissionRequest::DEPOSIT && $r->depositWaiting()) {
                throw ValidationException::withMessages(['request' => __('The customer\'s advance is being checked. Try again once it is checked.')]);
            }
            $this->release($r);
            // The artist stops: any advance goes back to the customer.
            $this->settleDeposit($r, keep: false);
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

    /**
     * A paid advance still with the request, when it ends: back to the customer (the team sends it and records the
     * transaction ID), or kept by the artist less our commission, usable at once.
     */
    private function settleDeposit(CommissionRequest $r, bool $keep): void
    {
        if (!$r->deposit_paid_at || $r->deposit_outcome !== null) {
            return;
        }
        if (!$keep) {
            $r->forceFill(['deposit_outcome' => CommissionRequest::DEPOSIT_REFUND_DUE])->save();
            DB::afterCommit(function () use ($r) {
                $staff = User::permission(Permission::ManagePayouts->value)->where('status', 'active')
                    ->whereKeyNot($r->user_id)->whereKeyNot((int) $r->artist?->user_id)->get();
                Notification::send($staff, new CommissionDepositForStaff($r, refund: true));
            });

            return;
        }
        $artist = $r->artist;
        $amount = (float) $r->deposit_amount;
        $cut = app(Commission::class)->forSale($artist, (float) $r->quote_price);
        $commission = round((float) $cut['commission'] * $amount / max(1, (float) $r->quote_price), 2);
        $label = mb_substr(__('Advance kept: custom artwork request #:id', ['id' => $r->id]), 0, 255);
        ArtistTransaction::record($artist, TransactionType::Sale, $amount, [
            'entry_key' => "deposit:commission:{$r->id}", 'reference_type' => $r->getMorphClass(), 'reference_id' => $r->id,
            'available_at' => now(), 'description' => $label,
        ]);
        if ($commission > 0) {
            ArtistTransaction::record($artist, TransactionType::Commission, -1 * $commission, [
                'entry_key' => "deposit-commission:commission:{$r->id}", 'reference_type' => $r->getMorphClass(), 'reference_id' => $r->id,
                'available_at' => now(), 'description' => mb_substr((float) $cut['rate'] . '% · ' . $label, 0, 255),
            ]);
        }
        $r->forceFill(['deposit_outcome' => CommissionRequest::DEPOSIT_KEPT, 'deposit_settled_at' => now()])->save();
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

    /** The team acts on someone else's request only: never on their own, as customer or as artist. */
    private function asStaff(CommissionRequest $request, User $staff, callable $change): CommissionRequest
    {
        $request->loadMissing('artist');
        if ((int) $request->user_id === (int) $staff->id || (int) $request->artist?->user_id === (int) $staff->id) {
            throw ValidationException::withMessages(['request' => __('You can\'t act on your own request.')]);
        }

        return DB::transaction(function () use ($request, $change) {
            $r = CommissionRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            $change($r);

            return $r->load('artist');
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
