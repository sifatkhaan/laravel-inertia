<?php

namespace App\Services;

use App\Notifications\CheckoutCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * One-time email codes for guest checkout. The code is kept only as a keyed hash in the visitor's own session,
 * so it works in the browser that asked for it and nowhere else. A code lives 10 minutes and allows 5 tries;
 * a new one can be asked for after a minute, at most 5 times an hour for one email address.
 */
class EmailCode
{
    public const MINUTES = 10;

    public const TRIES = 5;

    public const RESEND_SECONDS = 60;

    public const PER_HOUR = 5;

    private const KEY = 'guest_checkout';

    public function send(Request $request, string $name, string $email): void
    {
        $state = $this->state($request);
        if ($state && $state['email'] === $email && now()->timestamp - $state['sent_at'] < self::RESEND_SECONDS) {
            throw ValidationException::withMessages(['email' => __('Wait a minute before asking for a new code.')]);
        }
        $limit = 'email-code:' . hash('sha256', $email);
        if (RateLimiter::tooManyAttempts($limit, self::PER_HOUR)) {
            throw ValidationException::withMessages(['email' => __('Too many codes for this email. Try again in an hour.')]);
        }
        RateLimiter::hit($limit, 3600);

        $code = (string) random_int(100000, 999999);
        $request->session()->put(self::KEY, [
            'name' => $name, 'email' => $email, 'hash' => $this->hash($code, $email),
            'sent_at' => now()->timestamp, 'expires_at' => now()->addMinutes(self::MINUTES)->timestamp, 'tries' => 0,
        ]);
        Notification::route('mail', $email)->notifyNow(new CheckoutCode($code, self::MINUTES));
    }

    /** Checks the code; on success forgets it and returns the name and email that were proven. */
    public function verify(Request $request, string $code): array
    {
        $state = $this->state($request);
        if (!$state || now()->timestamp > $state['expires_at'] || $state['tries'] >= self::TRIES) {
            $this->forget($request);
            throw ValidationException::withMessages(['code' => __('This code has expired. Ask for a new one.')]);
        }
        if (!hash_equals($state['hash'], $this->hash($code, $state['email']))) {
            $state['tries']++;
            $request->session()->put(self::KEY, $state);
            $left = self::TRIES - $state['tries'];
            throw ValidationException::withMessages(['code' => $left > 0
                ? __('That code is not right. :count tries left.', ['count' => app()->getLocale() === 'bn' ? strtr((string) $left, ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']) : $left])
                : __('This code has expired. Ask for a new one.')]);
        }
        $this->forget($request);

        return ['name' => $state['name'], 'email' => $state['email']];
    }

    /** What the page may show: the email the code went to and when a new one can be asked for. */
    public function pending(Request $request): ?array
    {
        $state = $this->state($request);
        if (!$state || now()->timestamp > $state['expires_at']) {
            return null;
        }

        return ['name' => $state['name'], 'email' => $state['email'],
            'resend_in' => max(0, self::RESEND_SECONDS - (now()->timestamp - $state['sent_at']))];
    }

    public function forget(Request $request): void
    {
        $request->session()->forget(self::KEY);
    }

    private function state(Request $request): ?array
    {
        return $request->session()->get(self::KEY);
    }

    private function hash(string $code, string $email): string
    {
        return hash_hmac('sha256', $email . '|' . $code, config('app.key'));
    }
}
