<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Checkout;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The bKash and Nagad numbers customers send money to, and the cash-on-delivery limit (step 3.3). These
 * decide where customers' money goes, so: `manage settings`, a fresh password, and the activity log.
 * While a number is empty, checkout shows a clearly marked demo number that can't receive money.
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
            ],
            'demoNumber' => Checkout::DEMO_NUMBER,
        ]);
    }

    public function update(Request $request)
    {
        foreach (['bkash_number', 'nagad_number'] as $field) {
            $request->merge([$field => Phone::normalize($request->input($field))]);
        }
        $data = $request->validate([
            'bkash_number' => ['nullable', 'regex:' . Phone::PATTERN],
            'nagad_number' => ['nullable', 'regex:' . Phone::PATTERN],
            'cod_max_amount' => ['nullable', 'integer', 'min:0', 'max:10000000'],
        ], [
            'bkash_number.regex' => __('Enter a Bangladeshi mobile number, like 01712345678.'),
            'nagad_number.regex' => __('Enter a Bangladeshi mobile number, like 01712345678.'),
        ]);

        DB::transaction(function () use ($data) {
            Setting::set('payment.manual_bkash_number', $data['bkash_number'] ?? null);
            Setting::set('payment.manual_nagad_number', $data['nagad_number'] ?? null);
            Setting::set('order.cod_max_amount', isset($data['cod_max_amount']) ? (int) $data['cod_max_amount'] : null);
        });

        return back()->with('success', __('Payment settings saved.'));
    }

    private function stored(string $key): ?string
    {
        $value = Setting::get($key);

        return is_string($value) && Phone::isValid($value) ? $value : null;
    }
}
