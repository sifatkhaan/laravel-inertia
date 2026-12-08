<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\User;
use App\Services\RegistrationFee;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Coupons for the artist registration fee (order coupons come with checkout).
 * Coupons are switched off, never deleted, so the record of who used them stays.
 */
class CouponController extends Controller
{
    public function index(RegistrationFee $fees)
    {
        $coupons = Coupon::query()
            ->where('scope', Coupon::SCOPE_REGISTRATION)
            ->with('user:id,name,email')
            ->latest('id')
            ->paginate(25)
            ->through(fn (Coupon $coupon) => [
                'id' => $coupon->id,
                'code' => $coupon->code,
                'type' => $coupon->type,
                'value' => (float) $coupon->value,
                'max_discount' => $coupon->max_discount !== null ? (float) $coupon->max_discount : null,
                'usage_limit' => $coupon->usage_limit,
                'used_count' => $coupon->used_count,
                'per_user_limit' => $coupon->per_user_limit,
                'user' => $coupon->user ? ['name' => $coupon->user->name, 'email' => $coupon->user->email] : null,
                'starts_at' => $coupon->starts_at?->toIso8601String(),
                'ends_at' => $coupon->ends_at?->toIso8601String(),
                'is_active' => $coupon->is_active,
                'expired' => $coupon->ends_at?->isPast() ?? false,
            ]);

        return inertia('Admin/Coupons', [
            'coupons' => $coupons,
            'fee' => (float) $fees->amount(),
            'types' => Coupon::TYPES,
        ]);
    }

    public function store(Request $request)
    {
        $request->merge([
            'code' => RegistrationFee::normalizeCode($request->input('code')),
            'email' => $request->filled('email') ? strtolower(trim($request->input('email'))) : null,
        ]);

        $validated = $request->validate([
            'code' => ['required', 'regex:/^[A-Z0-9-]{3,40}$/', Rule::unique('coupons', 'code')],
            'type' => ['required', Rule::in(Coupon::TYPES)],
            'value' => ['exclude_if:type,free', 'required', 'numeric', 'min:1',
                Rule::when($request->input('type') === Coupon::TYPE_PERCENT, ['max:100'], ['max:1000000'])],
            'max_discount' => ['exclude_unless:type,percent', 'nullable', 'numeric', 'min:1', 'max:1000000'],
            'usage_limit' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'per_user_limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'email' => ['nullable', 'email', Rule::exists('users', 'email')],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:now', 'after_or_equal:starts_at'],
        ], [
            'code.regex' => __('Use 3 to 40 capital letters, digits or dashes.'),
            'email.exists' => __('No account uses this email.'),
        ]);

        Coupon::create([
            'code' => $validated['code'],
            'scope' => Coupon::SCOPE_REGISTRATION,
            'type' => $validated['type'],
            'value' => $validated['type'] === Coupon::TYPE_FREE ? 0 : $validated['value'],
            'max_discount' => $validated['max_discount'] ?? null,
            'usage_limit' => $validated['usage_limit'] ?? null,
            'per_user_limit' => $validated['per_user_limit'] ?? null,
            'user_id' => $validated['email'] ? User::where('email', $validated['email'])->value('id') : null,
            'starts_at' => $validated['starts_at'] ?? null,
            'ends_at' => $validated['ends_at'] ?? null,
            'is_active' => true,
        ]);

        return back()->with('success', __('Coupon :code created.', ['code' => $validated['code']]));
    }

    public function toggle(Coupon $coupon)
    {
        abort_unless($coupon->scope === Coupon::SCOPE_REGISTRATION, 404);
        $coupon->update(['is_active' => !$coupon->is_active]);

        return back()->with('success', $coupon->is_active ? __('Coupon switched on.') : __('Coupon switched off.'));
    }
}
