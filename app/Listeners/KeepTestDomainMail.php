<?php

namespace App\Listeners;

use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Mail to the reserved ".test" domain (demo and test accounts) is never sent: it could not arrive anyway, and
 * trying would only harm the sending account's reputation. It is saved as an HTML file under
 * storage/app/demo/emails instead, so the demo can be followed (handover codes, refund notices, ...).
 */
class KeepTestDomainMail
{
    public function handle(MessageSending $event): ?bool
    {
        $to = array_map(fn ($a) => strtolower($a->getAddress()), $event->message->getTo());
        if (!$to || array_filter($to, fn ($a) => !str_ends_with($a, '.test'))) {
            return null; // a real address is in it: send as usual
        }
        if (app()->runningUnitTests()) {
            return null; // tests use their own mail fakes
        }
        $dir = storage_path('app/demo/emails');
        File::ensureDirectoryExists($dir);
        $name = now()->format('Y-m-d_His') . '_' . Str::before($to[0], '@') . '_' . Str::lower(Str::random(4)) . '.html';
        $subject = e((string) $event->message->getSubject());
        $body = $event->message->getHtmlBody() ?? nl2br(e((string) $event->message->getTextBody()));
        File::put($dir . '/' . $name, '<p style="font:14px sans-serif;background:#ffe;padding:8px">To: ' . e(implode(', ', $to))
            . ' · ' . now()->toDateTimeString() . '<br><b>' . $subject . '</b></p>' . $body);

        return false;
    }
}
