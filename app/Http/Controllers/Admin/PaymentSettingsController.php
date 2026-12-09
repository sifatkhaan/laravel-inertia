<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Checkout;
use App\Services\DeliveryTier;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The bKash and Nagad numbers customers send money to, and the cash-on-delivery limit (step 3.3). These
 * decide where customers' money goes, so: `manage settings`, a fresh password, and the activity log.
 * While a number is empty, checkout shows a clearly marked demo number that can't receive money.
 * Also the limits for valuable artworks (step 3.8): from what price a parcel gets secured or hand delivery,
 * and the transit insurance rate.
 */
class PaymentSettingsController extends Controller
{
    public function edit()
    {
        return inertia('Admin/Settings/Payments', [
            'settings' => [
                'bkash_number' => $this->stored('payment.manual_bkash_number'),
                'nagad_number' => $this->stored('payment.manual_nagad_number'),
                'cod_max_amount' => Checkout::codLimit(),
                'secured_min_amount' => DeliveryTier::securedMin(),
                'white_glove_min_amount' => DeliveryTier::whiteGloveMin(),
                'insurance_rate_percent' => DeliveryTier::insuranceRate(),
            ],
            'demoNumber' => Checkout::DEMO_NUMBER,
        ]);
    }

    public function update(Request $request)
    {
        foreach (['bkash_number', 'nagad_number'] as $field) {
            $request->merge([$field => Phone::normalize($request->input($field))]);
        }
        // A form that leaves the valuable-artwork limits out keeps the current ones.
        $request->mergeIfMissing([
            'secured_min_amount' => (int) DeliveryTier::securedMin(),
            'white_glove_min_amount' => (int) DeliveryTier::whiteGloveMin(),
            'insurance_rate_percent' => DeliveryTier::insuranceRate(),
        ]);
        $data = $request->validate([
            'bkash_number' => ['nullable', 'regex:' . Phone::PATTERN],
            'nagad_number' => ['nullable', 'regex:' . Phone::PATTERN],
            'cod_max_amount' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'secured_min_amount' => ['required', 'integer', 'min:1000', 'max:100000000'],
            'white_glove_min_amount' => ['required', 'integer', 'gt:secured_min_amount', 'max:100000000'],
            'insurance_rate_percent' => ['required', 'numeric', 'min:0', 'max:10'],
        ], [
            'white_glove_min_amount.gt' => __('Hand delivery must start above the secured delivery amount.'),
            'bkash_number.regex' => __('Enter a Bangladeshi mobile number, like 01712345678.'),
            'nagad_number.regex' => __('Enter a Bangladeshi mobile number, like 01712345678.'),
        ]);

        DB::transaction(function () use ($data) {
            Setting::set('payment.manual_bkash_number', $data['bkash_number'] ?? null);
            Setting::set('payment.manual_nagad_number', $data['nagad_number'] ?? null);
            Setting::set('order.cod_max_amount', isset($data['cod_max_amount']) ? (int) $data['cod_max_amount'] : null);
            Setting::set('delivery.secured_min_amount', (int) $data['secured_min_amount']);
            Setting::set('delivery.white_glove_min_amount', (int) $data['white_glove_min_amount']);
            Setting::set('delivery.insurance_rate_percent', round((float) $data['insurance_rate_percent'], 2));
        });

        return back()->with('success', __('Payment settings saved.'));
    }

    private function stored(string $key): ?string
    {
        $value = Setting::get($key);

        return is_string($value) && Phone::isValid($value) ? $value : null;
    }
}
