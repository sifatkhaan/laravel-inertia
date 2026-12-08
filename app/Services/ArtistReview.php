<?php

namespace App\Services;

use App\Enums\ArtistStatus;
use App\Enums\RegistrationStatus;
use App\Enums\Role;
use App\Models\ArtistProfile;
use App\Models\ArtistRegistration;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\ArtistStatusChanged;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin decisions on artists (step 1.5): approve, reject, suspend, reinstate, commission and fee.
 * Every change runs in a transaction with the profile row locked, so two admins can't decide at once,
 * and only allowed moves are possible (for example, only a sent application can be approved).
 */
class ArtistReview
{
    public const FEE_WAIVE = 'waive';

    public const FEE_DISCOUNT = 'discount';

    public const FEE_LATER = 'later';

    public const FEE_DECISIONS = [self::FEE_WAIVE, self::FEE_DISCOUNT, self::FEE_LATER];

    public static function minimumCommission(): float
    {
        return (float) Setting::get('commission.minimum_rate', 15);
    }

    /**
     * @param  array{commission_rate: ?float, fee: string, amount_due: ?string, fee_note: ?string}  $decision
     */
    public function approve(ArtistProfile $profile, User $admin, array $decision): void
    {
        $this->change($profile, [ArtistStatus::PendingReview], function (ArtistProfile $profile) use ($admin, $decision) {
            $profile->forceFill([
                'status' => ArtistStatus::Approved,
                'commission_rate' => $decision['commission_rate'] ?? null,
                'rejection_reason' => null,
                'suspension_reason' => null,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ])->save();

            // What was checked is marked as checked (a later change by the artist clears it again).
            $profile->verification()->first()?->forceFill(['status' => 'verified', 'verified_by' => $admin->id, 'verified_at' => now()])->save();
            $profile->payoutMethods()->where('is_default', true)->first()?->forceFill(['verified_at' => now()])->save();

            if ($registration = $this->registrationOf($profile)) {
                $this->applyFee($registration, $admin, $decision['fee'], $decision['amount_due'] ?? null, $decision['fee_note'] ?? null);
            }

            $profile->user->assignRole(Role::Artist->value);
        }, ArtistStatusChanged::APPROVED);
    }

    public function reject(ArtistProfile $profile, User $admin, string $reason): void
    {
        $this->change($profile, [ArtistStatus::PendingReview], function (ArtistProfile $profile) use ($admin, $reason) {
            $profile->forceFill([
                'status' => ArtistStatus::Rejected, // the artist can fix the application and send it again
                'rejection_reason' => $reason,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ])->save();
            $profile->verification()->first()?->forceFill(['status' => 'rejected', 'verified_by' => $admin->id, 'verified_at' => now()])->save();
        }, ArtistStatusChanged::REJECTED);
    }

    public function suspend(ArtistProfile $profile, User $admin, string $reason): void
    {
        $this->change($profile, [ArtistStatus::Approved], function (ArtistProfile $profile) use ($admin, $reason) {
            $profile->forceFill([
                'status' => ArtistStatus::Suspended,
                'suspension_reason' => $reason,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ])->save();
            // No artist rights while suspended (the shop account stays).
            $profile->user->removeRole(Role::Artist->value);
        }, ArtistStatusChanged::SUSPENDED);
    }

    public function reinstate(ArtistProfile $profile, User $admin): void
    {
        $this->change($profile, [ArtistStatus::Suspended], function (ArtistProfile $profile) use ($admin) {
            $profile->forceFill([
                'status' => ArtistStatus::Approved,
                'suspension_reason' => null,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ])->save();
            $profile->user->assignRole(Role::Artist->value);
        }, ArtistStatusChanged::REINSTATED);
    }

    /** Null means the default rate. Never below the minimum (checked by the caller and again here). */
    public function setCommission(ArtistProfile $profile, ?float $rate): void
    {
        abort_if($rate !== null && $rate < self::minimumCommission(), 422);

        DB::transaction(function () use ($profile, $rate) {
            ArtistProfile::whereKey($profile->id)->lockForUpdate()->firstOrFail()
                ->forceFill(['commission_rate' => $rate])->save();
        });
    }

    /** Changes the fee decision later (until it is paid). */
    public function setFee(ArtistProfile $profile, User $admin, string $decision, ?string $amountDue, ?string $note): void
    {
        DB::transaction(function () use ($profile, $admin, $decision, $amountDue, $note) {
            $registration = ArtistRegistration::where('artist_profile_id', $profile->id)->latest('id')->lockForUpdate()->first();
            abort_unless($registration && $registration->isLocked(), 409);
            abort_if($registration->status === RegistrationStatus::Paid, 409);
            $this->applyFee($registration, $admin, $decision, $amountDue, $note);
        });
    }

    /** The highest amount an admin may ask for: the fee after the artist's coupon. */
    public static function maxDue(ArtistRegistration $registration): string
    {
        return bcsub((string) $registration->fee, (string) self::couponDiscount($registration), 2);
    }

    private static function couponDiscount(ArtistRegistration $registration): string
    {
        return (string) ($registration->coupon_id
            ? ($registration->coupon?->redemptions()->whereMorphedTo('redeemable', $registration)->value('discount_amount') ?? '0.00')
            : '0.00');
    }

    private function applyFee(ArtistRegistration $registration, User $admin, string $decision, ?string $amountDue, ?string $note): void
    {
        $max = self::maxDue($registration);
        $due = match ($decision) {
            self::FEE_WAIVE => '0.00',
            self::FEE_DISCOUNT => bcadd((string) $amountDue, '0', 2),
            default => $max,
        };
        abort_unless(bccomp($due, '0', 2) >= 0 && bccomp($due, $max, 2) <= 0, 422);

        $registration->forceFill([
            'discount' => bcsub((string) $registration->fee, $due, 2),
            'amount_due' => $due,
            'status' => match (true) {
                bccomp($due, '0', 2) === 0 => RegistrationStatus::Waived,
                bccomp($due, $max, 2) < 0 => RegistrationStatus::Discounted,
                default => RegistrationStatus::Due,
            },
            'waived_by' => $decision === self::FEE_LATER ? null : $admin->id,
            'waiver_note' => $note ? trim($note) : null,
        ])->save();
    }

    private function registrationOf(ArtistProfile $profile): ?ArtistRegistration
    {
        return ArtistRegistration::where('artist_profile_id', $profile->id)->latest('id')->lockForUpdate()->first();
    }

    /** @param list<ArtistStatus> $from */
    private function change(ArtistProfile $profile, array $from, callable $apply, string $event): void
    {
        $fresh = DB::transaction(function () use ($profile, $from, $apply) {
            $fresh = ArtistProfile::whereKey($profile->id)->lockForUpdate()->firstOrFail();
            if (!in_array($fresh->status, $from, true)) {
                // Someone else decided first, or the page was old.
                throw ValidationException::withMessages(['status' => __('This artist has changed since the page was opened. Please reload it.')]);
            }
            $apply($fresh);

            return $fresh;
        });

        // Email after the change is saved, so nobody is told about something that was rolled back.
        $fresh->user->notify(new ArtistStatusChanged($event, $fresh->rejection_reason ?? $fresh->suspension_reason));
    }
}
