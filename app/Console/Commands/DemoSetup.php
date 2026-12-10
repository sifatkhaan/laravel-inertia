<?php

namespace App\Console\Commands;

use App\Services\DemoData;
use Illuminate\Console\Command;
use RuntimeException;

/** Makes the three demo accounts and their artworks (see docs/DEMO.md). */
class DemoSetup extends Command
{
    protected $signature = 'demo:setup';

    protected $description = 'Create demo admin, artist and customer accounts with demo artworks (remove with demo:clean)';

    public function handle(DemoData $demo): int
    {
        try {
            $demo->setup();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info('Demo ready. The accounts and their password are in: ' . $demo->path('accounts.txt'));
        $this->line('Demo emails are saved (not sent) in: ' . $demo->path('emails'));
        $this->line('Walkthrough: docs/DEMO.md. Remove everything with: php artisan demo:clean');

        return self::SUCCESS;
    }
}
