<?php

namespace Tests\Feature;

use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\Category;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DemoDataSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_data_seeds_a_browsable_marketplace_and_can_run_twice()
    {
        Storage::fake('public');
        Storage::fake('originals');

        // The video copy is made by the queue; checked in ArtworkVideoTest, too slow for a 45 MB demo clip here.
        \Illuminate\Support\Facades\Queue::fake([\App\Jobs\ProcessArtworkVideo::class]);
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(12, Artwork::published()->count());
        $this->assertSame(2, ArtistProfile::count());
        $this->assertSame(3, Category::whereNull('parent_id')->count());
        $this->assertSame(6, Category::whereNotNull('parent_id')->count());
        $this->assertTrue(ArtistProfile::first()->user->hasRole('artist'));

        $artwork = Artwork::firstWhere('slug', 'tree-root');
        $video = $artwork->getFirstMedia('video');
        $this->assertSame('originals', $video->disk); // the demo video is private too
        $this->assertSame(\App\Services\ArtworkVideos::PROCESSING, \App\Services\ArtworkVideos::status($video));
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\ProcessArtworkVideo::class);
        $this->assertStringContainsString('.webp', $artwork->imageUrl());
        $this->assertSame(12, \Spatie\MediaLibrary\MediaCollections\Models\Media::where('collection_name', 'images')->count());
        $this->get("/art/{$artwork->slug}")->assertOk()->assertSee('Tree Root');
        $this->get("/category/{$artwork->category->parent_id}")->assertOk()->assertSee('Tree Root');
    }
}
