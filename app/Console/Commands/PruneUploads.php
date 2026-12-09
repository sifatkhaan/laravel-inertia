<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/** Deletes video uploads that were started but never finished, and leftovers of interrupted processing. */
class PruneUploads extends Command
{
    protected $signature = 'uploads:prune {--hours=24}';

    protected $description = 'Delete unfinished uploads older than a day';

    public function handle(): int
    {
        $before = now()->subHours((int) $this->option('hours'))->getTimestamp();
        $removed = 0;

        $files = array_merge(
            glob(storage_path('app/uploads/*.part')) ?: [],
            glob(storage_path('app/originals/incoming/*')) ?: [],
        );
        foreach ($files as $file) {
            if (is_file($file) && filemtime($file) < $before) {
                @unlink($file);
                $removed++;
            }
        }
        foreach (glob(storage_path('app/video-work/*'), GLOB_ONLYDIR) ?: [] as $directory) {
            if (filemtime($directory) < $before) {
                File::deleteDirectory($directory);
                $removed++;
            }
        }

        $this->info("{$removed} item(s) removed.");

        return self::SUCCESS;
    }
}
