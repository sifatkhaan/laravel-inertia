<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Commission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Commission rules (step 1.7): minimum and default rate, lower rates on expensive work, a cap per artwork,
 * and the no-deals-outside period. Behind `manage settings` and a fresh password; every change is in the activity log.
 * Changing these changes the Artist Agreement text, so approved artists are asked to accept it again.
 */
class CommissionSettingsController extends Controller
{
    public function edit(Commission $commission)
    {
        $default = (float) Setting::get('commission.default_rate', 15);

        return inertia('Admin/Settings/Commission', [
            'settings' => [
                'minimum_rate' => (float) Setting::get('commission.minimum_rate', 15),
                'default_rate' => $default,
                'tiers' => Commission::tiers(),
                'max_per_item' => Commission::maxPerItem(),
                'lock_months' => Commission::lockMonths(),
            ],
            'examples' => $commission->examples($default),
            'maxTiers' => Commission::MAX_TIERS,
        ]);
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'minimum_rate' => ['required', 'numeric', 'min:5', 'max:50'],
            'default_rate' => ['required', 'numeric', 'gte:minimum_rate', 'max:50'],
            'tiers' => ['present', 'array', 'max:' . Commission::MAX_TIERS],
            'tiers.*.above' => ['required', 'integer', 'min:1000', 'max:100000000', 'distinct'],
            'tiers.*.rate' => ['required', 'numeric', 'min:1', 'lt:minimum_rate'],
            'max_per_item' => ['nullable', 'integer', 'min:100', 'max:10000000'],
            'lock_months' => ['required', 'integer', 'min:1', 'max:36'],
        ], [
            'tiers.*.rate.lt' => __('A band must be lower than the minimum rate.'),
            'tiers.*.above.distinct' => __('Each band needs a different amount.'),
        ]);

        $tiers = collect($validated['tiers'])
            ->map(fn ($tier) => ['above' => (int) $tier['above'], 'rate' => (float) $tier['rate']])
            ->sortBy('above')->values();
        // Higher prices never pay a higher rate than a lower band.
        foreach ($tiers as $i => $tier) {
            if ($i > 0 && $tier['rate'] > $tiers[$i - 1]['rate']) {
                return back()->withErrors(['tiers' => __('A higher band cannot have a higher rate than the band below it.')]);
            }
        }

        DB::transaction(function () use ($validated, $tiers) {
            Setting::set('commission.minimum_rate', (float) $validated['minimum_rate']);
            Setting::set('commission.default_rate', (float) $validated['default_rate']);
            Setting::set('commission.tiers', $tiers->all());
            Setting::set('commission.max_per_item', isset($validated['max_per_item']) ? (int) $validated['max_per_item'] : null);
            Setting::set('bypass.lock_months', (int) $validated['lock_months']);
        });

        return back()->with('success', __('Commission rules saved.'));
    }
}
