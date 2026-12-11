<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Order;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Coupons for customers' orders (step 5.3). The discount comes off the artworks' price only (not delivery,
 * gift wrap or insurance), and is paid by the platform: artists still earn their full share. A coupon is
 * counted when the order is placed, under a row lock, and given back if the order is cancelled.
 */
class OrderCoupons
{
    /** Order coupons: a share off or an amount off ("free" is only for the registration fee). */
    public const TYPES = [Coupon::TYPE_PERCENT, Coupon::TYPE_FIXED];

    /**
     * The coupon for this code if $user may use it on artworks worth $subtotal now.
     *
     * @throws ValidationException with a message under "coupon"
     */
    public static function couponFor(string $code, User $user, float $subtotal, bool $lock = false): Coupon
    {
        $code = RegistrationFee::normalizeCode($code);
        $invalid = fn (string $message, array $replace = []) => ValidationException::withMessages(['coupon' => __($message, $replace)]);
        $coupon = $code === '' ? null : Coupon::where('code', $code)->when($lock, fn ($q) => $q->lockForUpdate())->first();

        if (!$coupon || !$coupon->is_active || $coupon->scope !== Coupon::SCOPE_ORDER || !in_array($coupon->type, self::TYPES, true)
            || ($coupon->user_id !== null && $coupon->user_id !== $user->id)) {
            throw $invalid('This coupon code is not valid.');
        }
        if ($coupon->starts_at?->isFuture()) {
            throw $invalid('This coupon cannot be used yet.');
        }
        if ($coupon->ends_at?->isPast()) {
            throw $invalid('This coupon has expired.');
        }
        if ($coupon->min_amount !== null && $subtotal < (float) $coupon->min_amount) {
            throw $invalid('This coupon is for orders of :amount or more.', ['amount' => '৳' . number_format((float) $coupon->min_amount)]);
        }
        if ($coupon->usage_limit !== null && $coupon->used_count >= $coupon->usage_limit) {
            throw $invalid('This coupon has been used up.');
        }
        if ($coupon->per_user_limit !== null && $coupon->redemptions()->where('user_id', $user->id)->count() >= $coupon->per_user_limit) {
            throw $invalid('You have already used this coupon.');
        }

        return $coupon;
    }

    /** Taka off $subtotal: never more than the artworks cost, whole taka only. */
    public static function discount(Coupon $coupon, float $subtotal): float
    {
        $off = $coupon->type === Coupon::TYPE_PERCENT
            ? floor($subtotal * (float) $coupon->value / 100)
            : (float) $coupon->value;
        if ($coupon->max_discount !== null) {
            $off = min($off, (float) $coupon->max_discount);
        }

        return round(max(0, min($off, $subtotal)), 2);
    }

    /** Counts the coupon for a placed order (inside the checkout transaction, coupon row locked). */
    public static function redeem(Coupon $coupon, Order $order, User $user, float $discount): void
    {
        $redemption = new CouponRedemption;
        $redemption->forceFill([
            'coupon_id' => $coupon->id,
            'user_id' => $user->id,
            'redeemable_type' => $order->getMorphClass(),
            'redeemable_id' => $order->id,
            'discount_amount' => $discount,
        ])->save();
        $coupon->increment('used_count');
    }

    /** A cancelled order gives its coupon use back. Safe to call more than once. */
    public static function release(Order $order): void
    {
        if (!$order->coupon_id) {
            return;
        }
        $coupon = Coupon::whereKey($order->coupon_id)->lockForUpdate()->first();
        $deleted = CouponRedemption::where('coupon_id', $order->coupon_id)->whereMorphedTo('redeemable', $order)->delete();
        if ($coupon && $deleted > 0 && $coupon->used_count > 0) {
            $coupon->decrement('used_count');
        }
    }
}
