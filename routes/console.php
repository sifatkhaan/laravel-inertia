<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| This file is where you may define all of your Closure based console
| commands. Each Closure is bound to a command instance allowing a
| simple approach to interacting with each command's IO methods.
|
*/

// Nightly backup (needs "php artisan schedule:work" running, or a cron job on the server).
Schedule::command('backup:clean')->dailyAt('01:00');
Schedule::command('backup:run')->dailyAt('01:30');
Schedule::command('backup:monitor')->dailyAt('03:00');
// Activity log entries older than a year are removed (config/activitylog.php).
Schedule::command('activitylog:clean')->weekly();
// Video uploads started but never finished (step 2.3).
Schedule::command('uploads:prune')->hourly();
// Guest carts nobody came back to (step 3.1).
Schedule::command('carts:prune')->daily();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Checks the mail settings in .env: php artisan mail:test you@example.com
Artisan::command('mail:test {to : Address to send the test mail to}', function (string $to) {
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        $this->error('That is not an email address.');

        return 1;
    }

    $mailer = config('mail.default');
    if ($mailer === 'log') {
        $this->warn('MAIL_MAILER is "log": the mail goes to storage/logs/laravel.log, not to an inbox.');
    }

    try {
        Illuminate\Support\Facades\Mail::raw(
            'This is a test mail from Borno Bilash. If you can read this, email works.',
            fn ($message) => $message->to($to)->subject('Borno Bilash: test mail'),
        );
    } catch (Throwable $e) {
        // Shows the reason (wrong password, blocked port…) but never the password itself.
        $this->error('Sending failed: ' . $e->getMessage());

        return 1;
    }

    $this->info("Sent with \"{$mailer}\" to {$to}. Check the inbox (and the spam folder).");

    return 0;
})->purpose('Send a test mail to check the mail settings');

// Notices under the bell older than 90 days.
Artisan::command('notices:prune', function () {
    $days = \App\Http\Controllers\NoticeController::KEEP_DAYS;
    $this->info(\Illuminate\Notifications\DatabaseNotification::where('created_at', '<', now()->subDays($days))->delete() . ' notice(s) removed.');
})->purpose('Remove old notices');
Schedule::command('notices:prune')->daily();

// Parcels an artist didn't confirm in time are cancelled and go back on sale (step 3.5).
Schedule::command('shipments:expire')->hourly();

// Price offers nobody answered, or that weren't bought in time, end (step 3.9).
Artisan::command('offers:expire', function () {
    $this->info(\App\Services\OfferDesk::expire() . ' offer(s) expired.');
})->purpose('Mark price offers past their time as expired');
Schedule::command('offers:expire')->hourly();

// Automatic withdrawals: free money is set aside once a day for artists' checked accounts; ones the artist
// didn't answer go to the team when their time is up (checked every hour).
Artisan::command('payouts:auto {--release-only : Only pass on withdrawals whose time is up}', function (\App\Services\PayoutDesk $desk) {
    $this->info($desk->releaseDue() . ' automatic withdrawal(s) passed to the team.');
    if (!$this->option('release-only')) {
        $this->info($desk->scheduleAutomatic() . ' automatic withdrawal(s) set up.');
    }
})->purpose('Set up automatic withdrawals and pass on the ones whose time is up');
Schedule::command('payouts:auto')->dailyAt('10:00')->timezone('Asia/Dhaka');
Schedule::command('payouts:auto --release-only')->hourly();

// Online payments (step 6.2): finds payments whose customer never came back, and lets go of orders not paid in time.
Artisan::command('payments:check {--late : Look for money that came after an order was cancelled}', function (\App\Services\OnlinePayments $payments) {
    if ($this->option('late')) {
        $this->info($payments->checkLate() . ' late payment(s) found.');

        return;
    }
    $c = $payments->checkOpen();
    $this->info("{$c['paid']} paid, {$c['cancelled']} cancelled, {$c['unsure']} could not be checked.");
})->purpose('Ask SSLCommerz about unfinished online payments');
Schedule::command('payments:check')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('payments:check --late')->hourly()->withoutOverlapping(30);
