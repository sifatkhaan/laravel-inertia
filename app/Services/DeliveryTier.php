<?php

namespace App\Services;

use App\Models\Setting;

/**
 * Delivery by value (step 3.8, plan part 14.1). A parcel's tier follows the price of what is in it:
 *   standard     below ৳50,000: courier, booked with the declared value
 *   secured      ৳50,000 to ৳1,50,000: courier's valuables service, transit insurance, handover code
 *   white_glove  above ৳1,50,000: no courier; the artist or our own person hands it over at an agreed time
 * The limits and the insurance rate are settings. The higher tiers are never cash on delivery.
 */
class DeliveryTier
{
    public const STANDARD = 'standard';

    public const SECURED = 'secured';

    public const WHITE_GLOVE = 'white_glove';

    public const TIERS = [self::STANDARD, self::SECURED, self::WHITE_GLOVE];

    /** Who hands over a white-glove parcel (it takes the courier field's place). */
    public const HAND_CARRIERS = ['artist', 'platform'];

    public static function securedMin(): float
    {
        return (float) Setting::get('delivery.secured_min_amount', 50000);
    }

    public static function whiteGloveMin(): float
    {
        return (float) Setting::get('delivery.white_glove_min_amount', 150000);
    }

    /** Transit insurance, as a percentage of the parcel's value. */
    public static function insuranceRate(): float
    {
        return (float) Setting::get('delivery.insurance_rate_percent', 1);
    }

    public static function for(float $value): string
    {
        return match (true) {
            $value >= self::whiteGloveMin() => self::WHITE_GLOVE,
            $value >= self::securedMin() => self::SECURED,
            default => self::STANDARD,
        };
    }

    public static function insurance(float $value, string $tier): float
    {
        return $tier === self::STANDARD ? 0.0 : round($value * self::insuranceRate() / 100, 2);
    }

    /** Secured and hand-delivered parcels are only handed over against the customer's code. */
    public static function needsCode(string $tier): bool
    {
        return $tier !== self::STANDARD;
    }
}
