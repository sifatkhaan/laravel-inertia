<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Emails the admins when the live site breaks. The same fault is sent once an hour, and at most ten emails go out
 * an hour. The email says where the fault is, never what the visitor typed; the full details stay in the log.
 */
class ErrorAlert
{
    private const PER_HOUR = 10;

    private static bool $sending = false;

    public static function send(Throwable $e): void
    {
        if (self::$sending || !config('security.error_alerts')) {
            return;
        }
        self::$sending = true;
        try {
            $where = Str::after(str_replace('\\', '/', $e->getFile()), str_replace('\\', '/', base_path()) . '/') . ':' . $e->getLine();
            if (!Cache::add('error-alert:' . md5($e::class . $where), 1, 3600)) {
                return;
            }
            Cache::add('error-alerts-sent', 0, 3600);
            if (Cache::increment('error-alerts-sent') > self::PER_HOUR) {
                return;
            }
            $to = array_filter([config('security.error_email')])
                ?: User::role(Role::Admin->value)->where('status', 'active')->pluck('email')->reject(fn ($m) => str_ends_with($m, '.invalid'))->all();
            if (!$to) {
                return;
            }
            $request = app()->runningInConsole() ? null : request();
            // The error's own message is left out: a database error repeats the values, such as someone's email.
            $lines = [
                'Something broke on ' . config('app.name') . '.', '',
                'What: ' . $e::class, 'Where: ' . $where,
                'Page: ' . ($request ? $request->method() . ' /' . ltrim((string) $request->route()?->uri(), '/') : 'background job or command'),
                'When: ' . now()->toDateTimeString() . ' ' . config('app.timezone'), '',
                'The full error is in storage/logs on the server. The same error is not sent again for an hour.',
            ];
            foreach ($to as $address) {
                Mail::raw(implode("\n", $lines), fn ($m) => $m->to($address)->subject('Error on the site: ' . class_basename($e)));
            }
        } catch (Throwable) {
            // Mail or cache may be what broke. The error itself is already in the log.
        } finally {
            self::$sending = false;
        }
    }
}
