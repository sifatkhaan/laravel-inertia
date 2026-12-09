<?php

namespace App\Http\Controllers;

use App\Models\Address;
use App\Support\Bangladesh;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The address book (step 3.2). Signed-in people only; every address is looked up inside the person's own list,
 * so nobody can read or change someone else's. Addresses are personal data: they are not written to the
 * activity log, and an order keeps its own frozen copy (Address::toSnapshot), so editing one later never
 * changes an old order.
 */
class AddressController extends Controller
{
    public const MAX = 10;

    public function index(Request $request)
    {
        return inertia('Account/Addresses', [
            'addresses' => $request->user()->addresses()->orderByDesc('is_default')->latest('id')->get()
                ->map(fn (Address $a) => $this->present($a)),
            'divisions' => Bangladesh::options(),
            'max' => self::MAX,
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        if ($user->addresses()->count() >= self::MAX) {
            return back()->withErrors(['address' => __('You can keep up to :count addresses. Delete one first.', ['count' => self::MAX])]);
        }
        $data = $this->validated($request);

        DB::transaction(function () use ($user, $data) {
            $first = !$user->addresses()->exists();
            if ($data['is_default'] || $first) {
                $user->addresses()->update(['is_default' => false]);
                $data['is_default'] = true;
            }
            $user->addresses()->create($data);
        });

        return $this->back($request, __('Address saved.'));
    }

    public function update(Request $request, int $address)
    {
        $model = $request->user()->addresses()->findOrFail($address);
        $data = $this->validated($request);

        DB::transaction(function () use ($request, $model, $data) {
            if ($data['is_default']) {
                $request->user()->addresses()->whereKeyNot($model->id)->update(['is_default' => false]);
            } elseif ($model->is_default) {
                $data['is_default'] = true; // there is always one default; choose another to move it
            }
            $model->update($data);
        });

        return $this->back($request, __('Address saved.'));
    }

    public function makeDefault(Request $request, int $address)
    {
        $model = $request->user()->addresses()->findOrFail($address);
        DB::transaction(function () use ($request, $model) {
            $request->user()->addresses()->update(['is_default' => false]);
            $model->update(['is_default' => true]);
        });

        return back()->with('success', __('Default address changed.'));
    }

    public function destroy(Request $request, int $address)
    {
        $model = $request->user()->addresses()->findOrFail($address);
        DB::transaction(function () use ($request, $model) {
            $model->delete();
            // The next address becomes the default, so checkout always has one.
            if ($model->is_default && ($next = $request->user()->addresses()->latest('id')->first())) {
                $next->update(['is_default' => true]);
            }
        });

        return back()->with('success', __('Address deleted.'));
    }

    private function validated(Request $request): array
    {
        $request->merge(['phone' => Phone::normalize($request->input('phone')) ?? $request->input('phone')]);
        $data = $request->validate([
            'label' => ['nullable', 'string', 'max:40'],
            'recipient_name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'regex:' . Phone::PATTERN],
            'division' => ['required', Rule::in(Bangladesh::divisions())],
            'district' => ['required', Rule::in(Bangladesh::districtsOf($request->input('division')))],
            'upazila' => ['nullable', 'string', 'max:50'],
            'area' => ['nullable', 'string', 'max:100'],
            'address_line' => ['required', 'string', 'max:255'],
            'postcode' => ['nullable', 'regex:/^\d{4}$/'],
            'is_default' => ['boolean'],
        ], [
            'phone.regex' => __('Enter a Bangladeshi mobile number, like 01712345678.'),
            'district.in' => __('Choose a district in the chosen division.'),
            'postcode.regex' => __('A postcode has 4 digits.'),
        ]);
        // One line each, no hidden control characters.
        foreach (['label', 'recipient_name', 'upazila', 'area', 'address_line'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = trim(preg_replace('/[\p{Cc}\s]+/u', ' ', $data[$field]));
            }
        }
        $data['is_default'] = (bool) ($data['is_default'] ?? false);

        return $data;
    }

    /** After saving from the cart or checkout, go back there with the new address chosen. */
    private function back(Request $request, string $message)
    {
        $to = ['cart' => 'cart.index', 'checkout' => 'checkout'][$request->input('return')] ?? null;
        if ($to) {
            $latest = $request->user()->addresses()->latest('updated_at')->latest('id')->first();

            return redirect()->route($to, ['address' => $latest?->id])->with('success', $message);
        }

        return back()->with('success', $message);
    }

    private function present(Address $a): array
    {
        return $a->only('id', 'label', 'recipient_name', 'phone', 'division', 'district', 'upazila', 'area', 'address_line', 'postcode', 'is_default')
            + ['division_name' => Bangladesh::divisionName($a->division), 'district_name' => Bangladesh::districtName($a->district)];
    }
}
