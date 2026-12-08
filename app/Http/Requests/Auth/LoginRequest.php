<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use App\Support\Phone;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    private const MAX_ATTEMPTS = 5;

    public function rules(): array
    {
        return [
            'login' => ['required', 'string', 'max:255'], // email or mobile number
            'password' => ['required', 'string'],
            'remember' => ['boolean'],
        ];
    }

    /** @throws ValidationException */
    public function authenticate(): User
    {
        $this->ensureIsNotRateLimited();

        $login = trim($this->string('login'));
        $field = str_contains($login, '@') ? 'email' : 'phone';
        $value = $field === 'phone' ? Phone::normalize($login) : Str::lower($login);

        if (!Auth::attempt([$field => $value, 'password' => $this->string('password')], $this->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey(), 60);

            throw ValidationException::withMessages(['login' => __('auth.failed')]);
        }

        /** @var User $user */
        $user = Auth::user();
        if ($user->isBlocked()) {
            Auth::logout();
            throw ValidationException::withMessages(['login' => __('This account has been blocked. Please contact support.')]);
        }

        RateLimiter::clear($this->throttleKey());

        return $user;
    }

    private function ensureIsNotRateLimited(): void
    {
        if (!RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS)) {
            return;
        }

        event(new Lockout($this));
        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'login' => __('auth.throttle', ['seconds' => $seconds, 'minutes' => ceil($seconds / 60)]),
        ]);
    }

    private function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('login')) . '|' . $this->ip());
    }
}
