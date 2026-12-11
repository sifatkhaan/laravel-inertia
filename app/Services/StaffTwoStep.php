<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\StaffLoginCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Second step for the team's sign-in (step 6.4). After the password, an admin or moderator types a 6-digit
 * code sent to their email. The code is kept only as a keyed hash in their own session: it lives 10 minutes and
 * allows 5 tries. A browser can be trusted for 30 days; that mark is tied to the password, so changing the
 * password ends every trusted browser.
 */
class StaffTwoStep
{
    public const MINUTES = 10;

    public const TRIES = 5;

    public const RESEND_SECONDS = 60;

    public const PER_HOUR = 6;

    public const SESSION = 'auth.staff_verified';

    public const COOKIE = 'staff_device';

    private const CODE = 'staff_code';

    public static function enabled(): bool
    {
        return (bool) config('security.staff_two_step', true);
    }

    /** True when this user needs no code in this session. */
    public function passed(Request $request, User $user): bool
    {
        if (!self::enabled() || !$user->canAccessAdminPanel()) {
            return true;
        }
        if ((int) $request->session()->get(self::SESSION) === $user->id) {
            return true;
        }
        if ($this->trusted($request, $user)) {
            $request->session()->put(self::SESSION, $user->id);

            return true;
        }

        return false;
    }

    /** Sends a code unless a fresh one was sent less than a minute ago. */
    public function send(Request $request, User $user, bool $force = false): void
    {
        $state = $request->session()->get(self::CODE);
        $fresh = $state && $state['user'] === $user->id && now()->timestamp - $state['sent_at'] < self::RESEND_SECONDS;
        if ($fresh) {
            if ($force) {
                throw ValidationException::withMessages(['code' => __('Wait a minute before asking for a new code.')]);
            }

            return;
        }
        if (!$force && $state && $state['user'] === $user->id && now()->timestamp <= $state['expires_at']) {
            return; // a code is still waiting; opening the page again doesn't send another
        }
        $limit = 'staff-code:' . $user->id;
        if (RateLimiter::tooManyAttempts($limit, self::PER_HOUR)) {
            throw ValidationException::withMessages(['code' => __('Too many codes. Try again in an hour.')]);
        }
        RateLimiter::hit($limit, 3600);

        $code = (string) random_int(100000, 999999);
        $request->session()->put(self::CODE, [
            'user' => $user->id, 'hash' => $this->hash($code, $user), 'tries' => 0,
            'sent_at' => now()->timestamp, 'expires_at' => now()->addMinutes(self::MINUTES)->timestamp,
        ]);
        // Sent at once, never queued: the code is never stored anywhere but the email.
        $user->notifyNow(new StaffLoginCode($code, self::MINUTES, $request->ip()));
        activity('security')->causedBy($user)->event('staff-code-sent')->withProperties(['ip' => $request->ip()])->log('Sign-in code sent');
    }

    public function verify(Request $request, User $user, string $code, bool $trust): void
    {
        $state = $request->session()->get(self::CODE);
        if (!$state || $state['user'] !== $user->id || now()->timestamp > $state['expires_at'] || $state['tries'] >= self::TRIES) {
            $request->session()->forget(self::CODE);
            throw ValidationException::withMessages(['code' => __('This code has expired. Ask for a new one.')]);
        }
        if (!hash_equals($state['hash'], $this->hash($code, $user))) {
            $state['tries']++;
            $request->session()->put(self::CODE, $state);
            activity('security')->causedBy($user)->event('staff-code-wrong')->withProperties(['ip' => $request->ip()])->log('Wrong sign-in code');
            $left = self::TRIES - $state['tries'];
            throw ValidationException::withMessages(['code' => $left > 0
                ? __('That code is not right. :count tries left.', ['count' => \App\Support\LocalNumber::digits($left)])
                : __('This code has expired. Ask for a new one.')]);
        }

        $request->session()->forget(self::CODE);
        $request->session()->regenerate();
        $request->session()->put(self::SESSION, $user->id);
        if ($trust) {
            $days = (int) config('security.staff_trust_days', 30);
            $until = now()->addDays($days)->timestamp;
            Cookie::queue(Cookie::make(self::COOKIE, $user->id . '|' . $until . '|' . $this->deviceMark($user, $until), $days * 24 * 60,
                null, null, null, true, false, 'lax'));
        }
        activity('security')->causedBy($user)->event('staff-code-ok')->withProperties(['ip' => $request->ip(), 'trusted' => $trust])->log('Sign-in confirmed with code');
    }

    public function pending(Request $request, User $user): ?array
    {
        $state = $request->session()->get(self::CODE);
        if (!$state || $state['user'] !== $user->id || now()->timestamp > $state['expires_at']) {
            return null;
        }

        return ['resend_in' => max(0, self::RESEND_SECONDS - (now()->timestamp - $state['sent_at']))];
    }

    private function trusted(Request $request, User $user): bool
    {
        $parts = explode('|', (string) $request->cookie(self::COOKIE), 3);
        if (count($parts) !== 3 || (int) $parts[0] !== $user->id || (int) $parts[1] < now()->timestamp) {
            return false;
        }

        return hash_equals($this->deviceMark($user, (int) $parts[1]), $parts[2]);
    }

    /** Changes when the password or email changes, so those end every trusted browser. */
    private function deviceMark(User $user, int $until): string
    {
        return hash_hmac('sha256', 'staff-device|' . $user->id . '|' . $until . '|' . $user->email . '|' . $user->getAuthPassword(), config('app.key'));
    }

    private function hash(string $code, User $user): string
    {
        return hash_hmac('sha256', 'staff-code|' . $user->id . '|' . $code, config('app.key'));
    }
}
