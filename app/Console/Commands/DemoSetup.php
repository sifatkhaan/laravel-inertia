<?php

namespace App\Console\Commands;

use App\Services\DemoData;
use Illuminate\Console\Command;
use RuntimeException;

/** Makes the five demo accounts and their artworks, or only the ones missing (see docs/DEMO.md). */
class DemoSetup extends Command
{
    protected $signature = 'demo:setup';

    protected $description = 'Create the demo admin, two artists and two customers with demo artworks (start again with demo:reset, remove with demo:clean)';

    public function handle(DemoData $demo): int
    {
        try {
            $made = $demo->setup();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->line('Accounts added: ' . implode(', ', $made['added']));
        $this->info('Demo ready. The accounts and their password are in: ' . $demo->path('accounts.txt'));
        $this->line('Demo emails are saved (not sent) in: ' . $demo->path('emails'));
        $this->line('Walkthrough: docs/DEMO.md. Start again with: php artisan demo:reset. Remove everything with: php artisan demo:clean');

        return self::SUCCESS;
    }
}
