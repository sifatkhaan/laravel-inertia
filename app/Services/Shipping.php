<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\ShippingRate;
use App\Support\Bangladesh;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Delivery charges (step 3.2). Every artist sends their own parcel, so the charge is worked out per parcel:
 * the zone (inside or outside Dhaka) and the parcel's weight pick a band from `shipping_rates`; a parcel with
 * anything fragile (glass, sculpture) pays that band's extra for safe packing. Bands and settings are changed
 * by an admin (Admin → Shipping); all amounts are worked out here on the server, never taken from the browser.
 */
class Shipping
{
    public const ZONES = ['inside_dhaka', 'outside_dhaka'];

    /** Districts charged at the inside-Dhaka rate unless an admin changes the list. */
    public const DEFAULT_INSIDE = ['Dhaka'];

    /** Weight used for an artwork whose weight the artist hasn't given. */
    public const DEFAULT_WEIGHT_KG = 1.0;

    public const MAX_BANDS = 10;

    private const CACHE_KEY = 'shipping.rates';

    /** @return string[] */
    public static function insideDistricts(): array
    {
        $list = Setting::get('shipping.inside_dhaka_districts', self::DEFAULT_INSIDE);

        return is_array($list) ? array_values(array_intersect($list, Bangladesh::districts())) : self::DEFAULT_INSIDE;
    }

    public static function defaultWeight(): float
    {
        $weight = (float) Setting::get('shipping.default_weight_kg', self::DEFAULT_WEIGHT_KG);

        return $weight > 0 ? $weight : self::DEFAULT_WEIGHT_KG;
    }

    /** Null for a district that isn't on the list. */
    public static function zoneFor(?string $district): ?string
    {
        if (!$district || !in_array($district, Bangladesh::districts(), true)) {
            return null;
        }

        return in_array($district, self::insideDistricts(), true) ? 'inside_dhaka' : 'outside_dhaka';
    }

    /** Weight bands per zone, lightest first. */
    public static function rates(): Collection
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => ShippingRate::orderBy('zone')->orderBy('min_weight')
            ->get(['zone', 'min_weight', 'max_weight', 'fee', 'fragile_surcharge'])
            ->map(fn (ShippingRate $r) => [
                'zone' => $r->zone,
                'min_weight' => (float) $r->min_weight,
                'max_weight' => $r->max_weight === null ? null : (float) $r->max_weight,
                'fee' => (float) $r->fee,
                'fragile_surcharge' => (float) $r->fragile_surcharge,
            ])->values());
    }

    public static function forgetRates(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** The charge for one parcel: the band whose weight range holds it (the heaviest band above that). */
    public function parcel(string $zone, float $weightKg, bool $fragile): array
    {
        $bands = self::rates()->where('zone', $zone)->values();
        $band = $bands->first(fn ($b) => $b['max_weight'] === null || $weightKg <= $b['max_weight']) ?? $bands->last();
        $fee = (float) ($band['fee'] ?? 0);
        $extra = $fragile ? (float) ($band['fragile_surcharge'] ?? 0) : 0.0;

        return ['fee' => $fee, 'fragile_surcharge' => $extra, 'total' => round($fee + $extra, 2)];
    }

    /**
     * Charges for a set of parcels sent to one district.
     *
     * @param  array<int, array{artist: ?string, count: int, weight: float, fragile: bool}>  $parcels
     */
    public function quote(array $parcels, string $district): ?array
    {
        $zone = self::zoneFor($district);
        if (!$zone) {
            return null;
        }
        // The tier and its insurance follow each parcel's value (step 3.8).
        $priced = array_map(function ($p) use ($zone) {
            $tier = DeliveryTier::for((float) ($p['value'] ?? 0));

            return $p + $this->parcel($zone, $p['weight'], $p['fragile'])
                + ['tier' => $tier, 'insurance' => DeliveryTier::insurance((float) ($p['value'] ?? 0), $tier)];
        }, $parcels);

        return [
            'district' => $district,
            'district_name' => Bangladesh::districtName($district),
            'zone' => $zone,
            'parcels' => $priced,
            'total' => round(array_sum(array_column($priced, 'total')), 2),
            'insurance' => round(array_sum(array_column($priced, 'insurance')), 2),
        ];
    }
}
