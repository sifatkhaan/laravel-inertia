<?php

namespace App\Services;

use App\Enums\Permission;
use App\Enums\PayoutStatus;
use App\Enums\TransactionType;
use App\Models\ArtistProfile;
use App\Models\ArtistTransaction;
use App\Models\Payout;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\PayoutUpdate;
use App\Support\LocalNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Artists withdrawing their money (step 4.2). Only money whose holding time is over can be asked for. The
 * moment an artist asks, a "payout" line takes it out of their ledger, so it can't be asked for twice; if the
 * team rejects the request or the artist cancels it, a matching line puts it back. The team sends the money by
 * hand (bKash/Nagad/bank) to the artist's checked account and records the transaction ID.
 */
class PayoutDesk
{
    /** Transaction IDs from bKash, Nagad, Rocket or a bank: letters, digits and dashes. */
    public const REFERENCE = '/^[A-Za-z0-9-]{4,50}$/';

    public function __construct(private Ledger $ledger = new Ledger) {}

    public static function minimum(): int
    {
        return max(1, (int) Setting::get('payout.minimum', 500));
    }

    public function request(ArtistProfile $artist, User $by, float $amount): Payout
    {
        $amount = round($amount, 2);
        $payout = DB::transaction(function () use ($artist, $by, $amount) {
            // Locked first, so two requests at once can't both pass the checks below.
            $artist = ArtistProfile::whereKey($artist->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $artist->user_id === (int) $by->id && $artist->isApproved(), 403);
            $method = $artist->payoutMethods()->where('is_default', true)->first();
            if (!$method || !$method->verified_at) {
                throw ValidationException::withMessages(['amount' => __('Your payout account has not been checked yet. Please contact us.')]);
            }
            if (Payout::where('artist_profile_id', $artist->id)->whereIn('status', PayoutStatus::open())->exists()) {
                throw ValidationException::withMessages(['amount' => __('You already have a withdrawal waiting. Wait until it is sent.')]);
            }
            $available = $this->ledger->summary($artist)['available'];
            if ($amount < self::minimum() || $amount > $available) {
                throw ValidationException::withMessages(['amount' => $available < self::minimum()
                    ? __('You can withdraw once at least :min is free to withdraw.', ['min' => LocalNumber::taka(self::minimum())])
                    : __('Choose an amount from :min to :max.', ['min' => LocalNumber::taka(self::minimum()), 'max' => LocalNumber::taka($available)])]);
            }

            $payout = Payout::create([
                'artist_profile_id' => $artist->id, 'payout_method_id' => $method->id,
                'amount' => $amount, 'status' => PayoutStatus::Requested,
            ]);
            ArtistTransaction::record($artist, TransactionType::Payout, -$amount, [
                'entry_key' => "payout:{$payout->id}",
                'reference_type' => $payout->getMorphClass(), 'reference_id' => $payout->id,
                'description' => strtoupper($method->type) . ' ' . $method->maskedNumber(),
            ]);

            return $payout;
        });

        $staff = User::permission(Permission::ManagePayouts->value)->where('status', 'active')->whereKeyNot($by->id)->get();
        Notification::send($staff, new PayoutUpdate(PayoutUpdate::REQUESTED, $payout));

        return $payout;
    }

    /** The artist takes back a request the team hasn't started on. */
    public function cancel(Payout $payout, User $by): void
    {
        $this->settle($payout, [PayoutStatus::Requested], function (Payout $p) use ($by) {
            abort_unless((int) $p->artist->user_id === (int) $by->id, 404);
            $p->update(['status' => PayoutStatus::Cancelled]);
            $this->giveBack($p, 'cancelled');
        });
    }

    /** A team member takes it on, so two people don't both send the money. */
    public function start(Payout $payout, User $by): void
    {
        $this->settle($payout, [PayoutStatus::Requested], fn (Payout $p) => $p->update([
            'status' => PayoutStatus::Processing, 'processed_by' => $by->id,
        ]));
    }

    /** The money has been sent: record the transaction ID. */
    public function paid(Payout $payout, User $by, string $reference): void
    {
        $reference = strtoupper(trim($reference));
        if (!preg_match(self::REFERENCE, $reference)) {
            throw ValidationException::withMessages(['reference' => __('Enter the transaction ID: letters, digits and dashes.')]);
        }
        if (Payout::where('external_reference', $reference)->whereKeyNot($payout->id)->exists()) {
            throw ValidationException::withMessages(['reference' => __('This transaction ID is already used for another payout.')]);
        }
        $this->settle($payout, [PayoutStatus::Requested, PayoutStatus::Processing], function (Payout $p) use ($by, $reference) {
            if ($p->status === PayoutStatus::Processing && (int) $p->processed_by !== (int) $by->id) {
                throw ValidationException::withMessages(['reference' => __('Another team member is sending this one.')]);
            }
            $p->update(['status' => PayoutStatus::Paid, 'external_reference' => $reference, 'processed_by' => $by->id, 'processed_at' => now()]);
        });
        $payout->artist->user?->notify(new PayoutUpdate(PayoutUpdate::PAID, $payout->fresh()));
    }

    /** Not sent (wrong account, a problem to sort out first): the money goes back to the artist's balance. */
    public function reject(Payout $payout, User $by, string $note): void
    {
        $this->settle($payout, [PayoutStatus::Requested, PayoutStatus::Processing], function (Payout $p) use ($by, $note) {
            $p->update(['status' => PayoutStatus::Rejected, 'note' => $note, 'processed_by' => $by->id, 'processed_at' => now()]);
            $this->giveBack($p, 'rejected');
        });
        $payout->artist->user?->notify(new PayoutUpdate(PayoutUpdate::REJECTED, $payout->fresh()));
    }

    /**
     * The full account number, for the team member about to send the money. Only for a request still open,
     * and every look is logged.
     */
    public function revealNumber(Payout $payout, User $by): string
    {
        abort_unless($payout->isOpen() && $payout->method, 404);
        activity()->performedOn($payout)->causedBy($by)->event('payout-number-viewed')->log('Payout account number viewed');

        return (string) $payout->method->account_number;
    }

    private function giveBack(Payout $p, string $why): void
    {
        ArtistTransaction::record($p->artist, TransactionType::Payout, (float) $p->amount, [
            'entry_key' => "payout:{$p->id}:{$why}",
            'reference_type' => $p->getMorphClass(), 'reference_id' => $p->id,
            'description' => null, // shown as "Withdrawal returned" from its key
        ]);
    }

    /** @param  list<PayoutStatus>  $from */
    private function settle(Payout $payout, array $from, callable $change): void
    {
        DB::transaction(function () use ($payout, $from, $change) {
            $locked = Payout::whereKey($payout->id)->lockForUpdate()->firstOrFail();
            if (!in_array($locked->status, $from, true)) {
                throw ValidationException::withMessages(['payout' => __('This withdrawal has already moved on. Reload the page.')]);
            }
            $change($locked);
        });
    }
}
