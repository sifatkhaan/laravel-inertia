<?php

namespace App\Http\Controllers\Auth;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;

class RegisterController extends Controller
{
    public function create()
    {
        // Coming from "Sell your art": continue to the artist application afterwards.
        if (request()->boolean('artist')) {
            session()->put('url.intended', route('artist.apply.resume'));
        }

        return inertia('Auth/Register');
    }

    public function store(Request $request)
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
            'phone' => Phone::normalize($request->input('phone')),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'regex:' . Phone::PATTERN, 'unique:users,phone'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], [
            'phone.regex' => __('Enter a Bangladeshi mobile number, like 01712345678.'),
        ]);

        $user = User::create($validated + ['locale' => app()->getLocale()]); // the language they signed up in
        $user->assignRole(Role::Customer->value);

        event(new Registered($user));
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('verification.notice');
    }
}
