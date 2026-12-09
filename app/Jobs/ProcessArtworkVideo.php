<?php

namespace App\Jobs;

use App\Services\ArtworkVideos;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

/** Makes the shop copy, poster and preview of one artwork video in the background (step 2.3). */
class ProcessArtworkVideo implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** A 3-minute 4K video takes a few minutes; stays below the queue's retry_after (1800 s). */
    public int $timeout = 1500;
    public int $tries = 2;
    public int $backoff = 60;
    public bool $deleteWhenMissingModels = true;

    public function __construct(public Media $media)
    {
    }

    public function uniqueId(): string
    {
        return (string) $this->media->id;
    }

    public function handle(ArtworkVideos $videos): void
    {
        $videos->process($this->media);
    }

    public function failed(?Throwable $e): void
    {
        app(ArtworkVideos::class)->markFailed($this->media, $e?->getMessage());
    }
}
