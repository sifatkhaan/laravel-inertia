<?php

namespace App\Listeners;

use App\Models\User;
use App\Notifications\CheckoutCode;
use App\Notifications\StaffLoginCode;
use Illuminate\Notifications\Events\NotificationSending;

/**
 * Every email to a member also shows inside the site, under the bell: its subject and its link, nothing else
 * from the email (no codes, amounts in the text or reasons). One place, so new emails join by themselves.
 */
class KeepSiteNotice
{
    /** Sign-in and checkout codes are used within minutes, on the page that asked for them. */
    private const SKIP = [CheckoutCode::class, StaffLoginCode::class];

    /** Returns nothing on purpose: a listener that answers here could stop the email. */
    public function handle(NotificationSending $event): void
    {
        $user = $event->notifiable;
        $notification = $event->notification;
        if ($event->channel !== 'mail' || !$user instanceof User || !str_starts_with($notification::class, 'App\\Notifications\\')
            || in_array($notification::class, self::SKIP, true)) {
            return;
        }
        try {
            // notice(): the same message without the slow parts (a PDF).
            $mail = method_exists($notification, 'notice') ? $notification->notice($user) : $notification->toMail($user);
            // The id stays the same when a failed email is tried again, so it is kept once.
            $user->notifications()->firstOrCreate(['id' => $notification->id], [
                'type' => $notification::class,
                'data' => ['title' => mb_substr((string) $mail->subject, 0, 250), 'url' => self::path($mail->actionUrl)],
            ]);
        } catch (\Throwable $e) {
            report($e); // the email matters more
        }
    }

    /** Only the path on this site is kept, so a notice can never lead elsewhere. */
    private static function path(?string $url): ?string
    {
        $parts = parse_url((string) $url);
        $path = $parts['path'] ?? '';
        if (!$url || !str_starts_with($path, '/') || str_starts_with($path, '//') || ($parts['host'] ?? null) !== parse_url(url('/'), PHP_URL_HOST)) {
            return null;
        }

        return $path . (isset($parts['query']) ? "?{$parts['query']}" : '') . (isset($parts['fragment']) ? "#{$parts['fragment']}" : '');
    }
}
