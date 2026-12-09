<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
    public function create()
    {
        // Coming from "Sell your art": continue to the artist application afterwards.
        if (request()->boolean('artist')) {
            session()->put('url.intended', route('artist.apply.resume'));
        }

        return inertia('Auth/Login', ['status' => session('status'), 'login' => session('login_email')]);
    }

    public function store(LoginRequest $request)
    {
        $user = $request->authenticate();

        // Prevent session fixation.
        $request->session()->regenerate();
        // The password was just typed, so sensitive pages need not ask again for the next 15 minutes.
        $request->session()->passwordConfirmed();
        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        return redirect()->intended(route($user->canAccessAdminPanel() ? 'admin.dashboard' : 'index'));
    }

    public function destroy(Request $request)
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('index');
    }
}
