<?php

namespace App\Console\Commands;

use App\Services\DemoData;
use Illuminate\Console\Command;
use RuntimeException;

/** Starts the demo walkthrough again: clears what was done with the demo accounts, keeps the accounts (see docs/DEMO.md). */
class DemoReset extends Command
{
    protected $signature = 'demo:reset {--force : Do not ask for confirmation}';

    protected $description = 'Clear every demo order, payment, message and withdrawal, and give the demo artists fresh artworks (accounts stay)';

    public function handle(DemoData $demo): int
    {
        if (!$this->option('force') && !$this->confirm('Clear everything done with the demo accounts and start again? The accounts stay; real data is not touched.', true)) {
            return self::SUCCESS;
        }
        try {
            $counts = $demo->reset();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->table(['Removed', 'Count'], collect($counts)->map(fn ($n, $k) => [$k, $n])->values()->all());
        $this->info('Demo is fresh again. Accounts and password: ' . $demo->path('accounts.txt'));

        return self::SUCCESS;
    }
}
