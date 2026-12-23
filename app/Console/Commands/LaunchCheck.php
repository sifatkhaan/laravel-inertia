<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Run on the live server before opening the site, and after every change to .env (step 6.4):
 *   php artisan launch:check
 * It only reads settings; it changes nothing and prints no secret values.
 */
class LaunchCheck extends Command
{
    protected $signature = 'launch:check';

    protected $description = 'Check that the live server is set up safely (debug off, HTTPS cookies, mail, queue, ...)';

    public function handle(): int
    {
        $url = (string) config('app.url');
        $checks = [
            ['APP_ENV is production', app()->environment('production')],
            ['APP_DEBUG is off (no error details shown to visitors)', !config('app.debug')],
            ['APP_KEY is set', filled(config('app.key'))],
            ['APP_URL uses https', Str::startsWith($url, 'https://')],
            ['APP_URL is a real address, not localhost', !Str::contains($url, ['localhost', '127.0.0.1', '192.168.'])],
            ['Session cookie only over HTTPS (SESSION_SECURE_COOKIE)', (bool) config('session.secure')],
            ['Session data encrypted', (bool) config('session.encrypt')],
            ['Session cookie hidden from scripts', (bool) config('session.http_only')],
            ['Team sign-in code is on (STAFF_TWO_STEP)', (bool) config('security.staff_two_step')],
            ['Emails really go out (MAIL_MAILER is not log/array)', !in_array(config('mail.default'), ['log', 'array'], true)],
            ['Errors are emailed to the admins (ERROR_ALERTS)', (bool) config('security.error_alerts')],
            ['Background jobs use a queue, not "sync"', config('queue.default') !== 'sync'],
            ['LOG_LEVEL is not debug', config('logging.channels.' . config('logging.default') . '.level', 'debug') !== 'debug'
                && config('logging.channels.single.level', 'debug') !== 'debug'],
            ['public/storage link exists', file_exists(public_path('storage'))],
            ['No "npm run dev" file left (public/hot)', !is_file(public_path('hot'))],
            ['Built front end exists (public/build)', is_file(public_path('build/manifest.json'))],
            ['Online payment uses live keys, not the sandbox (SSLCZ_SANDBOX=false)', blank(config('services.sslcommerz.store_id')) || !config('services.sslcommerz.sandbox')],
            ['No .env inside public/', !is_file(public_path('.env'))],
        ];

        $failed = 0;
        $this->table(['', 'Check'], array_map(function ($c) use (&$failed) {
            $failed += $c[1] ? 0 : 1;

            return [$c[1] ? '<info>OK</info>' : '<error>FIX</error>', $c[0]];
        }, $checks));

        $this->line('Also on the server: the web root must be public/, a cron must run "php artisan schedule:run" every minute,');
        $this->line('a queue worker must run (supervisor), PHP expose_php=Off, and "php artisan optimize" after each deploy.');

        if ($failed) {
            $this->error("{$failed} thing(s) to fix before launch.");

            return self::FAILURE;
        }
        $this->info('Ready.');

        return self::SUCCESS;
    }
}
