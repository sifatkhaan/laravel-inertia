<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Asks for the password again before sensitive pages (payout details, later NID and
 * withdrawals), so someone using a phone left signed in cannot change where money goes.
 */
class ConfirmPasswordController extends Controller
{
    public function show()
    {
        return inertia('Auth/ConfirmPassword');
    }

    public function store(Request $request)
    {
        $request->validate(['password' => ['required', 'string']]);

        if (!Hash::check($request->input('password'), $request->user()->password)) {
            throw ValidationException::withMessages(['password' => __('auth.password')]);
        }

        $request->session()->passwordConfirmed();

        return redirect()->intended(route('index'));
    }
}
