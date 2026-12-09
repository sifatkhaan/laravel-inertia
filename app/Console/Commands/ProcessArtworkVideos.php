<?php

namespace App\Console\Commands;

use App\Jobs\ProcessArtworkVideo;
use App\Models\Artwork;
use App\Services\ArtworkVideos;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\Support\PathGenerator\PathGeneratorFactory;

/**
 * Prepares artwork videos uploaded before step 2.3: moves each original off the public disk (it used to be
 * served as-is) into private storage, then makes the marked 720p copy, poster and preview.
 */
class ProcessArtworkVideos extends Command
{
    protected $signature = 'artworks:process-videos {--sync : Prepare them now instead of through the queue} {--all : Also redo videos that are already prepared}';

    protected $description = 'Move older artwork videos to private storage and make their shop copies';

    public function handle(ArtworkVideos $videos): int
    {
        $media = Media::where('model_type', (new Artwork)->getMorphClass())->where('collection_name', 'video')->get();

        foreach ($media as $item) {
            if ($item->disk !== 'originals') {
                $path = PathGeneratorFactory::create($item)->getPath($item) . $item->file_name;
                $from = Storage::disk($item->disk);
                if (!$from->exists($path)) {
                    $this->warn("Video {$item->id}: file missing, skipped.");
                    continue;
                }
                Storage::disk('originals')->writeStream($path, $from->readStream($path));
                if (Storage::disk('originals')->size($path) !== $from->size($path)) {
                    $this->error("Video {$item->id}: copy incomplete, left where it was.");
                    continue;
                }
                $item->forceFill(['disk' => 'originals', 'conversions_disk' => 'public'])->save();
                $from->delete($path);
                $this->line("Video {$item->id}: original moved to private storage.");
            }

            if (!$this->option('all') && ArtworkVideos::status($item) === ArtworkVideos::READY) {
                continue;
            }

            $videos->markProcessing($item);
            if ($this->option('sync')) {
                $videos->process($item->fresh());
                $this->line("Video {$item->id}: " . ArtworkVideos::status($item->fresh()));
            } else {
                ProcessArtworkVideo::dispatch($item);
                $this->line("Video {$item->id}: queued.");
            }
        }

        $this->info("{$media->count()} video(s) checked.");

        return self::SUCCESS;
    }
}
