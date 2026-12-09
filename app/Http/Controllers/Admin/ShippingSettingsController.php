<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\ShippingRate;
use App\Services\Shipping;
use App\Support\Bangladesh;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Delivery charges (step 3.2): weight bands per zone, the extra for fragile parcels, which districts count as
 * inside Dhaka, and the weight used when an artist hasn't given one. Behind `manage settings` and a fresh
 * password; the bands and settings are written to the activity log.
 */
class ShippingSettingsController extends Controller
{
    public function edit(Shipping $shipping)
    {
        $rates = Shipping::rates();
        $example = fn (string $zone) => [
            'light' => $shipping->parcel($zone, 0.5, false)['total'],
            'heavy' => $shipping->parcel($zone, 3, false)['total'],
            'fragile' => $shipping->parcel($zone, 3, true)['total'],
        ];

        return inertia('Admin/Settings/Shipping', [
            'settings' => [
                'bands' => collect(Shipping::ZONES)->mapWithKeys(fn ($zone) => [$zone => $rates->where('zone', $zone)
                    ->map(fn ($r) => ['up_to' => $r['max_weight'], 'fee' => $r['fee'], 'fragile_surcharge' => $r['fragile_surcharge']])->values()]),
                'inside_districts' => Shipping::insideDistricts(),
                'default_weight' => Shipping::defaultWeight(),
            ],
            'examples' => ['inside_dhaka' => $example('inside_dhaka'), 'outside_dhaka' => $example('outside_dhaka')],
            'districts' => Bangladesh::options(),
            'maxBands' => Shipping::MAX_BANDS,
        ]);
    }

    public function update(Request $request)
    {
        $zones = implode(',', Shipping::ZONES);
        $data = $request->validate([
            'bands' => ['required', 'array:' . $zones],
            'bands.*' => ['required', 'array', 'min:1', 'max:' . Shipping::MAX_BANDS],
            'bands.*.*.up_to' => ['nullable', 'numeric', 'min:0.1', 'max:500'],
            'bands.*.*.fee' => ['required', 'numeric', 'min:0', 'max:100000'],
            'bands.*.*.fragile_surcharge' => ['required', 'numeric', 'min:0', 'max:100000'],
            'inside_districts' => ['required', 'array', 'min:1', 'max:64'],
            'inside_districts.*' => ['distinct', Rule::in(Bangladesh::districts())],
            'default_weight' => ['required', 'numeric', 'min:0.1', 'max:100'],
        ]);

        $rows = [];
        foreach (Shipping::ZONES as $zone) {
            $bands = collect($data['bands'][$zone] ?? [])->map(fn ($b) => [
                'up_to' => isset($b['up_to']) ? round((float) $b['up_to'], 2) : null,
                'fee' => round((float) $b['fee'], 2),
                'fragile_surcharge' => round((float) $b['fragile_surcharge'], 2),
            ]);
            // Exactly one open-ended band (the heaviest), and every other limit different.
            $open = $bands->whereNull('up_to');
            $limits = $bands->whereNotNull('up_to')->pluck('up_to');
            if ($open->count() !== 1 || $limits->unique()->count() !== $limits->count()) {
                return back()->withErrors(["bands.$zone" => __('Each zone needs one band without a limit (the heaviest), and every other limit must be different.')]);
            }
            $sorted = $bands->sortBy(fn ($b) => $b['up_to'] ?? PHP_FLOAT_MAX)->values();
            $min = 0;
            foreach ($sorted as $band) {
                $rows[] = ['zone' => $zone, 'min_weight' => $min, 'max_weight' => $band['up_to'],
                    'fee' => $band['fee'], 'fragile_surcharge' => $band['fragile_surcharge']];
                $min = $band['up_to'];
            }
        }

        DB::transaction(function () use ($rows, $data) {
            ShippingRate::query()->get()->each->delete(); // one by one, so each removal is logged
            foreach ($rows as $row) {
                ShippingRate::create($row);
            }
            Setting::set('shipping.inside_dhaka_districts', array_values($data['inside_districts']));
            Setting::set('shipping.default_weight_kg', round((float) $data['default_weight'], 2));
        });
        Shipping::forgetRates();

        return back()->with('success', __('Delivery charges saved.'));
    }
}
