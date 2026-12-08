<?php

namespace App\Services;

use App\Enums\RegistrationStatus;
use App\Models\ArtistProfile;
use App\Models\ArtistRegistration;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\RegistrationPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The artist registration fee (step 1.4). There is no online payment yet: the fee is
 * written down as "due" (or "waived" when a coupon covers all of it) and settled later.
 *
 * Money is handled as decimal strings with bcmath, never floats.
 * A coupon is counted only when the application is sent, inside a locked transaction,
 * so usage limits hold even when many artists use the same code at once.
 */
class RegistrationFee
{
    public function plan(): RegistrationPlan
    {
        return RegistrationPlan::where('is_active', true)->orderBy('id')->firstOrFail();
    }

    /** Today's fee, like "1000.00". */
    public function amount(): string
    {
        return $this->money($this->plan()->fee);
    }

    public static function normalizeCode(?string $code): string
    {
        return strtoupper(preg_replace('/\s+/', '', (string) $code));
    }

    /**
     * The coupon for this code if $user may use it on $fee now.
     *
     * @throws ValidationException with a message under "coupon"
     */
    public function couponFor(string $code, User $user, string $fee, ?ArtistRegistration $registration = null, bool $lock = false): Coupon
    {
        $code = self::normalizeCode($code);
        $invalid = fn (string $message) => ValidationException::withMessages(['coupon' => __($message)]);

        $coupon = $code === '' ? null : Coupon::where('code', $code)->when($lock, fn ($q) => $q->lockForUpdate())->first();

        // Unknown, switched off, for orders, or for someone else: all look the same, so codes can't be probed.
        if (!$coupon || !$coupon->is_active || $coupon->scope !== Coupon::SCOPE_REGISTRATION
            || ($coupon->user_id !== null && $coupon->user_id !== $user->id)) {
            throw $invalid('This coupon code is not valid.');
        }
        if ($coupon->starts_at?->isFuture()) {
            throw $invalid('This coupon cannot be used yet.');
        }
        if ($coupon->ends_at?->isPast()) {
            throw $invalid('This coupon has expired.');
        }
        if ($coupon->min_amount !== null && bccomp($fee, $this->money($coupon->min_amount), 2) < 0) {
            throw $invalid('This coupon code is not valid.');
        }

        $countedHere = $registration && $coupon->redemptions()->whereMorphedTo('redeemable', $registration)->exists();
        if (!$countedHere) {
            if ($coupon->usage_limit !== null && $coupon->used_count >= $coupon->usage_limit) {
                throw $invalid('This coupon has been used up.');
            }
            if ($coupon->per_user_limit !== null
                && $coupon->redemptions()->where('user_id', $user->id)->count() >= $coupon->per_user_limit) {
                throw $invalid('You have already used this coupon.');
            }
        }

        return $coupon;
    }

    /** How much the coupon takes off $fee (never more than the fee). */
    public function discount(Coupon $coupon, string $fee): string
    {
        $discount = match ($coupon->type) {
            Coupon::TYPE_FREE => $fee,
            Coupon::TYPE_PERCENT => bcdiv(bcmul($fee, $this->money($coupon->value), 4), '100', 2),
            Coupon::TYPE_FIXED => $this->money($coupon->value),
            default => '0.00',
        };
        if ($coupon->max_discount !== null && bccomp($discount, $this->money($coupon->max_discount), 2) > 0) {
            $discount = $this->money($coupon->max_discount);
        }

        return bccomp($discount, $fee, 2) > 0 ? $fee : $discount;
    }

    /** The artist's open (not yet locked) registration, created on first use, priced with $coupon. */
    public function prepare(ArtistProfile $profile, ?Coupon $coupon): ArtistRegistration
    {
        $registration = $profile->registration()->first() ?? new ArtistRegistration;
        abort_if($registration->isLocked(), 409);

        return $this->price($registration, $profile, $coupon);
    }

    /**
     * When the application is sent: re-price with today's fee, re-check the coupon under a row lock,
     * count it once, and lock the fee. Call inside a transaction.
     *
     * @throws ValidationException when the coupon can no longer be used
     */
    public function lock(ArtistProfile $profile, User $user): ArtistRegistration
    {
        $registration = ArtistRegistration::where('artist_profile_id', $profile->id)->latest('id')->lockForUpdate()->first();
        abort_unless($registration, 409);
        if ($registration->isLocked()) {
            return $registration; // sent before (and sent back): the fee stays as it was
        }

        $coupon = null;
        if ($registration->coupon_id) {
            $code = Coupon::whereKey($registration->coupon_id)->value('code');
            $coupon = $this->couponFor((string) $code, $user, $this->amount(), $registration, lock: true);
        }

        $this->price($registration, $profile, $coupon);

        if ($coupon && !$coupon->redemptions()->whereMorphedTo('redeemable', $registration)->exists()) {
            $redemption = new CouponRedemption;
            $redemption->forceFill([
                'coupon_id' => $coupon->id,
                'user_id' => $user->id,
                'redeemable_type' => $registration->getMorphClass(),
                'redeemable_id' => $registration->id,
                'discount_amount' => $registration->discount,
            ])->save();
            $coupon->increment('used_count');
        }

        $registration->forceFill(['locked_at' => now()])->save();

        return $registration;
    }

    /** Drops the coupon from an open registration (for example when it stopped being valid). */
    public function removeCoupon(ArtistProfile $profile): void
    {
        $registration = $profile->registration()->first();
        if ($registration && !$registration->isLocked()) {
            $this->price($registration, $profile, null);
        }
    }

    private function price(ArtistRegistration $registration, ArtistProfile $profile, ?Coupon $coupon): ArtistRegistration
    {
        $plan = $this->plan();
        $fee = $this->money($plan->fee);
        $discount = $coupon ? $this->discount($coupon, $fee) : '0.00';
        $due = bcsub($fee, $discount, 2);

        $registration->forceFill([
            'artist_profile_id' => $profile->id,
            'registration_plan_id' => $plan->id,
            'coupon_id' => $coupon?->id,
            'fee' => $fee,
            'discount' => $discount,
            'amount_due' => $due,
            'status' => bccomp($due, '0', 2) === 0 ? RegistrationStatus::Waived : RegistrationStatus::Due,
        ])->save();

        return $registration;
    }

    private function money(mixed $value): string
    {
        return bcadd((string) ($value ?? '0'), '0', 2);
    }
}
