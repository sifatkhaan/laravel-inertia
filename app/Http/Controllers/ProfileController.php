<?php

namespace App\Http\Controllers;

use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    public function edit(Request $request)
    {
        $user = $request->user();

        return inertia('Profile/Edit', [
            'profile' => $user->only('name', 'email', 'phone', 'locale') + [
                'email_verified' => $user->hasVerifiedEmail(),
            ],
            'canAskDeletion' => !$user->canAccessAdminPanel(),
            'deletionAskedAt' => \App\Models\AccountDeletionRequest::where('user_id', $user->id)
                ->where('status', \App\Models\AccountDeletionRequest::OPEN)->first()?->created_at?->toIso8601String(),
            'status' => session('status'),
        ]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
            'phone' => Phone::normalize($request->input('phone')),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'phone' => ['nullable', 'regex:' . Phone::PATTERN, Rule::unique('users')->ignore($user->id)],
            'locale' => ['required', Rule::in(['bn', 'en'])],
        ], [
            'phone.regex' => __('Enter a Bangladeshi mobile number, like 01712345678.'),
        ]);

        $user->fill($validated);
        $emailChanged = $user->isDirty('email');
        if ($emailChanged) {
            $user->email_verified_at = null;
        }
        if ($user->isDirty('phone')) {
            $user->phone_verified_at = null;
        }
        $user->save();
        // The saved language wins over an earlier header switch in this visit.
        $request->session()->put('locale', $user->locale);

        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }

        return back()->with('status', $emailChanged ? 'profile-updated-verify-email' : 'profile-updated');
    }

    public function updatePassword(Request $request)
    {
        $validated = $request->validateWithBag('password', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $request->user()->update(['password' => $validated['password']]);

        return back()->with('status', 'password-updated');
    }
}
