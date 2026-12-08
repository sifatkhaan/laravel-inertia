<?php

namespace App\Services;

use App\Models\ArtistProfile;
use App\Models\Setting;

/**
 * Commission on a sale (step 1.7). The artist's rate applies up to the first band; the part of the price
 * above each band uses that band's rate (never more than the artist's own rate), and the total can be capped
 * per artwork. All money maths with bcmath on decimal strings, so nothing is lost to float rounding.
 */
class Commission
{
    public const MAX_TIERS = 5;

    /** @return list<array{above: int, rate: float}> sorted by amount */
    public static function tiers(): array
    {
        return collect(Setting::get('commission.tiers', []))
            ->filter(fn ($tier) => is_array($tier) && isset($tier['above'], $tier['rate']))
            ->map(fn ($tier) => ['above' => (int) $tier['above'], 'rate' => (float) $tier['rate']])
            ->sortBy('above')->values()->all();
    }

    public static function maxPerItem(): ?int
    {
        $cap = Setting::get('commission.max_per_item');

        return $cap === null ? null : (int) $cap;
    }

    public static function lockMonths(): int
    {
        return (int) Setting::get('bypass.lock_months', 12);
    }

    /**
     * @return array{price: string, commission: string, earning: string, rate: float, capped: bool,
     *               parts: list<array{from: string, to: ?string, rate: float, amount: string}>}
     */
    public function forSale(ArtistProfile $artist, string|int|float $price): array
    {
        return $this->calculate($artist->effectiveCommissionRate(), $price);
    }

    public function calculate(float $baseRate, string|int|float $price): array
    {
        $price = bcadd((string) $price, '0', 2);
        abort_if(bccomp($price, '0', 2) < 0, 422);

        $bands = [['from' => '0', 'rate' => $baseRate]];
        foreach (self::tiers() as $tier) {
            // A band can only lower the rate, never raise it above the artist's own.
            $bands[] = ['from' => (string) $tier['above'], 'rate' => min($tier['rate'], $baseRate)];
        }

        $parts = [];
        $total = '0';
        foreach ($bands as $i => $band) {
            if (bccomp($price, $band['from'], 2) <= 0) {
                break;
            }
            $to = $bands[$i + 1]['from'] ?? null;
            $top = $to !== null && bccomp($price, $to, 2) > 0 ? $to : $price;
            $amount = bcdiv(bcmul(bcsub($top, $band['from'], 4), (string) $band['rate'], 4), '100', 4);
            $parts[] = ['from' => bcadd($band['from'], '0', 2), 'to' => $to === null ? null : bcadd($to, '0', 2), 'rate' => $band['rate'], 'amount' => self::round($amount)];
            $total = bcadd($total, $amount, 4);
        }

        $commission = self::round($total);
        $cap = self::maxPerItem();
        $capped = $cap !== null && bccomp($commission, (string) $cap, 2) > 0;
        if ($capped) {
            $commission = bcadd((string) $cap, '0', 2);
        }

        return [
            'price' => $price,
            'commission' => $commission,
            'earning' => bcsub($price, $commission, 2),
            'rate' => bccomp($price, '0', 2) > 0 ? (float) bcdiv(bcmul($commission, '100', 4), $price, 2) : $baseRate,
            'capped' => $capped,
            'parts' => $parts,
        ];
    }

    /** Worked examples for a rate, to show artists and admins what the rules mean in taka. */
    public function examples(float $baseRate, array $prices = [20000, 100000, 250000, 500000]): array
    {
        return array_map(fn ($price) => array_intersect_key($this->calculate($baseRate, $price), array_flip(['price', 'commission', 'earning', 'rate', 'capped'])), $prices);
    }

    /** Half up to 2 decimals (bcmath truncates). */
    private static function round(string $value): string
    {
        return bcadd($value, bccomp($value, '0', 4) >= 0 ? '0.005' : '-0.005', 2);
    }
}
