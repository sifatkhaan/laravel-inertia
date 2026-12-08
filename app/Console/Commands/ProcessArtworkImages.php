<?php

namespace App\Console\Commands;

use App\Models\Artwork;
use App\Services\ArtworkImages;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * For photos stored before step 2.2: adds the fingerprint and main colour, and remakes the public sizes
 * (new sizes, watermark on the large one). Originals are only read, never changed.
 */
class ProcessArtworkImages extends Command
{
    protected $signature = 'artworks:process-images {--resize : Also remake the public picture sizes (queued)}';

    protected $description = 'Fingerprint and colour older artwork photos, and optionally remake their public sizes';

    public function handle(ArtworkImages $images): int
    {
        $done = 0;
        Artwork::withTrashed()->with('media')->chunkById(50, function ($artworks) use ($images, &$done) {
            foreach ($artworks as $artwork) {
                foreach ($artwork->getMedia('images') as $media) {
                    if (DB::table('image_fingerprints')->where('media_id', $media->id)->exists()) {
                        continue;
                    }
                    try {
                        $photo = $images->prepare($media->getPath());
                    } catch (\Throwable $e) {
                        $this->warn("Photo {$media->id} of artwork {$artwork->id} could not be read: {$e->getMessage()}");
                        continue;
                    }
                    @unlink($photo['path']); // only the facts are needed here
                    $images->remember($media, $artwork, $photo['hash'], $photo['color'], $photo['family']);
                    $done++;
                }
                $images->refreshArtwork($artwork);
            }
        });
        $this->info("Fingerprinted {$done} photos.");

        if ($this->option('resize')) {
            $this->call('media-library:regenerate', ['modelType' => Artwork::class, '--force' => true]);
        }

        return self::SUCCESS;
    }
}
