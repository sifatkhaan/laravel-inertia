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
use App\Notifications\PayoutConfirmCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Artists withdrawing their money (step 4.2). Only money whose holding time is over can be asked for. The
 * moment an artist asks, a "payout" line takes it out of their ledger, so it can't be asked for twice; if the
 * team rejects the request or the artist cancels it, a matching line puts it back. The team sends the money by
 * hand (bKash/Nagad/bank) to the artist's checked account and records the transaction ID.
 *
 * Automatic withdrawals: once a day, free money (at least the minimum) is set aside for each artist's checked
 * account without them asking. They get an email with a code: entering it sends the withdrawal to the team at
 * once; "change account" stops it and turns automatic withdrawals off. Unanswered, it goes to the team after
 * CONFIRM_HOURS. Safeguards: only a team-checked account, checked at least COOL_DOWN_HOURS ago and not shared
 * with another artist; only money whose holding time is over; one open withdrawal at a time; the account is
 * checked again when the time is up. The team still sends the money by hand.
 */
class PayoutDesk
{
    /** Transaction IDs from bKash, Nagad, Rocket or a bank: letters, digits and dashes. */
    public const REFERENCE = '/^[A-Za-z0-9-]{4,50}$/';

    public function __construct(private Ledger $ledger = new Ledger) {}

    public const CONFIRM_HOURS = 48;

    /** A newly checked account waits this long before money is sent to it automatically. */
    public const COOL_DOWN_HOURS = 72;

    public const CODE_TRIES = 5;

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

    /**
     * Sets aside free money for every artist who has automatic withdrawals on. Returns how many were set up.
     * Artists who don't qualify are skipped silently; they can still ask by hand.
     */
    public function scheduleAutomatic(): int
    {
        $made = 0;
        $artists = ArtistProfile::where('status', \App\Enums\ArtistStatus::Approved->value)->where('auto_payout', true)
            ->whereDoesntHave('payouts', fn ($q) => $q->whereIn('status', PayoutStatus::open()))->pluck('id');
        foreach ($artists as $id) {
            try {
                $made += $this->scheduleFor($id) ? 1 : 0;
            } catch (\Throwable $e) {
                Log::warning('Automatic withdrawal skipped', ['artist' => $id, 'error' => $e->getMessage()]);
            }
        }

        return $made;
    }

    private function scheduleFor(int $artistId): bool
    {
        $code = (string) random_int(100000, 999999);
        $payout = DB::transaction(function () use ($artistId, $code) {
            $artist = ArtistProfile::whereKey($artistId)->lockForUpdate()->first();
            if (!$artist?->isApproved() || !$artist->auto_payout) {
                return null;
            }
            $method = $artist->payoutMethods()->where('is_default', true)->first();
            if (!$method || !$method->verified_at || $method->verified_at->gt(now()->subHours(self::COOL_DOWN_HOURS)) || $method->duplicates()->exists()) {
                return null;
            }
            if (Payout::where('artist_profile_id', $artist->id)->whereIn('status', PayoutStatus::open())->exists()) {
                return null;
            }
            $amount = floor($this->ledger->summary($artist)['available'] * 100) / 100;
            if ($amount < self::minimum()) {
                return null;
            }
            $payout = Payout::create([
                'artist_profile_id' => $artist->id, 'payout_method_id' => $method->id, 'amount' => $amount,
                'status' => PayoutStatus::Scheduled, 'automatic' => true,
                'release_at' => now()->addHours(self::CONFIRM_HOURS), 'confirm_code' => Hash::make($code),
            ]);
            ArtistTransaction::record($artist, TransactionType::Payout, -$amount, [
                'entry_key' => "payout:{$payout->id}",
                'reference_type' => $payout->getMorphClass(), 'reference_id' => $payout->id,
                'description' => strtoupper($method->type) . ' ' . $method->maskedNumber(),
            ]);

            return $payout;
        });
        if (!$payout) {
            return false;
        }
        // Sent now, not through the queue, so the code is never stored anywhere but in the email.
        $payout->artist->user?->notifyNow(new PayoutConfirmCode($payout, $code));

        return true;
    }

    /** The artist enters the emailed code: the withdrawal goes to the team now instead of waiting. */
    public function confirm(Payout $payout, User $by, string $code): void
    {
        $code = preg_replace('/\D/', '', $code);
        $ok = false;
        DB::transaction(function () use ($payout, $by, $code, &$ok) {
            $p = Payout::whereKey($payout->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $p->artist->user_id === (int) $by->id, 404);
            if ($p->status !== PayoutStatus::Scheduled) {
                throw ValidationException::withMessages(['code' => __('This withdrawal has already moved on. Reload the page.')]);
            }
            if ($p->confirm_attempts >= self::CODE_TRIES || !$p->confirm_code) {
                throw ValidationException::withMessages(['code' => __('Too many wrong codes. The withdrawal will go ahead by itself at the time shown, or you can stop it.')]);
            }
            if (!Hash::check($code, $p->confirm_code)) {
                $p->increment('confirm_attempts');

                return; // the failed try is saved; the error is raised after the transaction commits
            }
            $ok = true;
            $p->update(['status' => PayoutStatus::Requested, 'confirmed_at' => now(), 'confirm_code' => null]);
        });
        if (!$ok) {
            throw ValidationException::withMessages(['code' => __('That code is not right. Check the latest email from us.')]);
        }
        $this->tellTeam($payout->fresh());
    }

    /**
     * The artist does not want it sent to this account: the money goes back to their balance and automatic
     * withdrawals are turned off until they turn them on again.
     */
    public function stopAutomatic(Payout $payout, User $by): void
    {
        $this->settle($payout, [PayoutStatus::Scheduled], function (Payout $p) use ($by) {
            abort_unless((int) $p->artist->user_id === (int) $by->id, 404);
            $p->update(['status' => PayoutStatus::Cancelled, 'confirm_code' => null, 'note' => 'Stopped by the artist']);
            $this->giveBack($p, 'cancelled');
            ArtistProfile::whereKey($p->artist_profile_id)->update(['auto_payout' => false]);
        });
    }

    /**
     * Automatic withdrawals the artist did not answer go to the team once their time is up, if the account
     * is still the checked one they were set up for; otherwise they are stopped and the money goes back.
     */
    public function releaseDue(): int
    {
        $released = 0;
        foreach (Payout::where('status', PayoutStatus::Scheduled)->where('release_at', '<=', now())->pluck('id') as $id) {
            $sent = false;
            DB::transaction(function () use ($id, &$sent) {
                $p = Payout::whereKey($id)->lockForUpdate()->first();
                if ($p?->status !== PayoutStatus::Scheduled) {
                    return;
                }
                $method = $p->method;
                $stillGood = $method && $method->verified_at && $method->is_default && !$method->duplicates()->exists() && $p->artist?->isApproved();
                if (!$stillGood) {
                    $p->update(['status' => PayoutStatus::Cancelled, 'confirm_code' => null, 'note' => 'Payout account changed or not checked']);
                    $this->giveBack($p, 'cancelled');

                    return;
                }
                $p->update(['status' => PayoutStatus::Requested, 'confirm_code' => null]);
                $sent = true;
            });
            if ($sent) {
                $released++;
                $this->tellTeam(Payout::find($id));
            }
        }

        return $released;
    }

    private function tellTeam(Payout $payout): void
    {
        $staff = User::permission(Permission::ManagePayouts->value)->where('status', 'active')->whereKeyNot($payout->artist->user_id)->get();
        Notification::send($staff, new PayoutUpdate(PayoutUpdate::REQUESTED, $payout));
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
        abort_unless(in_array($payout->status, [PayoutStatus::Requested, PayoutStatus::Processing], true) && $payout->method, 404);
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
