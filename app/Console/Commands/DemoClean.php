<?php

namespace App\Console\Commands;

use App\Services\DemoData;
use Illuminate\Console\Command;
use RuntimeException;

/** Removes the demo accounts and everything made with them (see docs/DEMO.md). */
class DemoClean extends Command
{
    protected $signature = 'demo:clean {--force : Do not ask for confirmation}';

    protected $description = 'Delete the demo accounts and all demo data (orders, artworks, ledger, photos, ...)';

    public function handle(DemoData $demo): int
    {
        if (!$this->option('force') && !$this->confirm('Delete the demo accounts and everything made with them? Real data is not touched.', true)) {
            return self::SUCCESS;
        }
        try {
            $counts = $demo->clean();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        if (!$counts) {
            $this->info('No demo data found.');

            return self::SUCCESS;
        }
        $this->table(['Removed', 'Count'], collect($counts)->map(fn ($n, $what) => [$what, $n])->values()->all());
        $this->info('Demo data removed.');

        return self::SUCCESS;
    }
}
