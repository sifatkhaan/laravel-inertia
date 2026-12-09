<?php

namespace Tests\Feature;

use App\Enums\ArtworkStatus;
use App\Jobs\ProcessArtworkVideo;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\Category;
use App\Services\ArtistAgreement;
use App\Services\ArtworkVideos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Video upload in pieces, checks, and the marked 720p copy (step 2.3). Needs FFmpeg installed. */
class ArtworkVideoTest extends TestCase
{
    use RefreshDatabase;

    private const CHUNK = 5 * 1024 * 1024;

    /** @var list<string> */
    private array $temp = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (!is_file((string) config('media-library.ffmpeg_path'))) {
            $this->markTestSkipped('FFmpeg is not installed.');
        }
        Storage::fake('public');
        Storage::fake('originals');
    }

    protected function tearDown(): void
    {
        foreach ($this->temp as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    private function artist(): ArtistProfile
    {
        $profile = ArtistProfile::factory()->approved()->create(['display_name' => 'Nila Rahman']);
        app(ArtistAgreement::class)->accept($profile->user, $profile, $profile->display_name, request());

        return $profile;
    }

    private function draft(ArtistProfile $artist): Artwork
    {
        $category = Category::firstOrCreate(['slug' => 'test-paintings'], ['name' => 'Paintings', 'is_active' => true]);
        $this->actingAs($artist->user)->post('/artist/artworks', [
            'title_en' => 'River at dusk', 'description_en' => 'A watercolour of the river at dusk, painted on site.',
            'category_id' => $category->id, 'kind' => 'painting', 'width' => 40, 'height' => 30, 'unit' => 'cm',
            'ready_to_ship_days' => 3, 'price' => 12000,
        ])->assertSessionHasNoErrors();

        return Artwork::where('artist_profile_id', $artist->id)->latest('id')->firstOrFail();
    }

    /** A real video made by FFmpeg, with a fake GPS location in its metadata, like a phone video. */
    private function makeVideo(int $width = 1280, int $height = 720, int $seconds = 3, int $fps = 25, bool $noise = false): string
    {
        $path = sys_get_temp_dir() . '/test-video-' . uniqid() . '.mp4';
        $this->temp[] = $path;
        $source = $noise ? "nullsrc=s={$width}x{$height}:d={$seconds}:r={$fps},geq=random(1)*255:128:128" : "testsrc2=s={$width}x{$height}:d={$seconds}:r={$fps}";
        Process::run([
            config('media-library.ffmpeg_path'), '-v', 'error', '-y',
            '-f', 'lavfi', '-i', $source, '-f', 'lavfi', '-i', "sine=frequency=440:duration={$seconds}",
            '-c:v', 'libx264', '-preset', 'ultrafast', '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-shortest',
            '-metadata', 'location=+23.8103+090.4125/', '-metadata', 'title=Home studio', $path,
        ])->throw();

        return $path;
    }

    /** Sends a file the way the form does: open an upload, then 5 MB pieces. Returns the last response. */
    private function sendInPieces(Artwork $artwork, string $path, string $kind = 'artwork', string $extension = 'mp4')
    {
        $start = $this->postJson("/artist/artworks/{$artwork->id}/video/uploads", ['size' => filesize($path), 'extension' => $extension, 'kind' => $kind]);
        $start->assertOk();
        $upload = $start->json('upload');

        $handle = fopen($path, 'rb');
        $offset = 0;
        do {
            $bytes = fread($handle, self::CHUNK);
            $piece = tempnam(sys_get_temp_dir(), 'piece');
            $this->temp[] = $piece;
            file_put_contents($piece, $bytes);
            $response = $this->post("/artist/artworks/{$artwork->id}/video/uploads/{$upload}", [
                'offset' => $offset, 'chunk' => new UploadedFile($piece, 'chunk', 'application/octet-stream', null, true),
            ], ['Accept' => 'application/json']);
            $offset += strlen($bytes);
        } while ($response->isOk() && !$response->json('done'));
        fclose($handle);

        return $response;
    }

    public function test_a_video_sent_in_pieces_becomes_a_marked_720p_copy_without_metadata(): void
    {
        Queue::fake();
        $artist = $this->artist();
        $artwork = $this->draft($artist);
        // Random noise does not compress, so this file is several pieces long.
        $original = $this->makeVideo(1920, 1080, 4, 30, noise: true);
        $this->assertGreaterThan(self::CHUNK, filesize($original));

        $this->sendInPieces($artwork, $original)->assertOk()->assertJson(['done' => true]);

        $media = $artwork->fresh()->getFirstMedia('video');
        $this->assertSame('originals', $media->disk);
        $this->assertSame(filesize($original), $media->size);
        $this->assertDoesNotMatchRegularExpression('/test-video/', $media->file_name);
        $this->assertSame(ArtworkVideos::PROCESSING, ArtworkVideos::status($media));
        $this->assertSame([], glob(storage_path('app/uploads/*.part')));
        Queue::assertPushed(ProcessArtworkVideo::class);

        app(ArtworkVideos::class)->process($media);
        $media->refresh();
        $this->assertSame(ArtworkVideos::READY, ArtworkVideos::status($media));
        $this->assertTrue($artwork->fresh()->has_video);

        $copy = $media->getCustomProperty('video');
        $directory = $media->id . '/conversions/';
        foreach (['file', 'poster', 'preview'] as $key) {
            Storage::disk('public')->assertExists($directory . $copy[$key]);
        }
        $this->assertSame([1280, 720], [$copy['width'], $copy['height']]);

        $probe = json_decode(Process::run([
            config('media-library.ffprobe_path'), '-v', 'error', '-show_entries', 'format=duration:format_tags:stream=codec_name,width,height',
            '-of', 'json', Storage::disk('public')->path($directory . $copy['file']),
        ])->output(), true);
        $this->assertSame('h264', $probe['streams'][0]['codec_name']);
        $this->assertSame(1280, $probe['streams'][0]['width']);
        $this->assertSame('aac', $probe['streams'][1]['codec_name']);
        $tags = json_encode($probe['format']['tags'] ?? []);
        $this->assertStringNotContainsString('23.8103', $tags);
        $this->assertStringNotContainsString('Home studio', $tags);

        $preview = json_decode(Process::run([
            config('media-library.ffprobe_path'), '-v', 'error', '-show_entries', 'format=duration:stream=codec_type,height', '-of', 'json',
            Storage::disk('public')->path($directory . $copy['preview']),
        ])->output(), true);
        $this->assertLessThanOrEqual(ArtworkVideos::PREVIEW_SECONDS + 0.5, (float) $preview['format']['duration']);
        $this->assertCount(1, $preview['streams']); // no sound
        $this->assertSame(360, $preview['streams'][0]['height']);

        // The shop only ever gets the marked copy.
        $this->assertStringEndsWith($copy['file'], $artwork->fresh()->videoUrl());
        $this->assertStringContainsString('/storage/', $artwork->fresh()->videoUrl());

        // Removing the video removes the private original and the public copies.
        $this->delete("/artist/artworks/{$artwork->id}/video/{$media->id}")->assertRedirect();
        Storage::disk('public')->assertMissing($directory . $copy['file']);
        Storage::disk('originals')->assertMissing($media->id . '/' . $media->file_name);
        $this->assertFalse($artwork->fresh()->has_video);
    }

    public function test_portrait_phone_videos_are_turned_upright(): void
    {
        Queue::fake();
        $artist = $this->artist();
        $artwork = $this->draft($artist);
        // Stored 1280x720 with a "turn 90°" note, the way phones save upright video.
        $sideways = $this->makeVideo(1280, 720, 2);
        $rotated = sys_get_temp_dir() . '/rotated-' . uniqid() . '.mp4';
        $this->temp[] = $rotated;
        Process::run([config('media-library.ffmpeg_path'), '-v', 'error', '-y', '-display_rotation', '90', '-i', $sideways, '-c', 'copy', $rotated])->throw();

        $this->actingAs($artist->user);
        $this->sendInPieces($artwork, $rotated)->assertOk();
        $media = $artwork->fresh()->getFirstMedia('video');
        app(ArtworkVideos::class)->process($media);

        $copy = $media->fresh()->getCustomProperty('video');
        $this->assertSame([720, 1280], [$copy['width'], $copy['height']]);
    }

    public function test_files_that_are_not_suitable_videos_are_refused(): void
    {
        Queue::fake();
        $artist = $this->artist();
        $artwork = $this->draft($artist);

        // Not a video at all, only named like one.
        $fake = tempnam(sys_get_temp_dir(), 'fake');
        $this->temp[] = $fake;
        file_put_contents($fake, "#EXTM3U\n#EXT-X-MEDIA-SEQUENCE:0\n#EXTINF:10.0,\nhttp://127.0.0.1/secret\n#EXT-X-ENDLIST\n");
        $this->sendInPieces($artwork, $fake)->assertStatus(422)->assertJsonPath('message', __('This file is not a video we can read. Use an MP4 or MOV video.'));

        // Too small.
        $this->sendInPieces($artwork, $this->makeVideo(640, 360, 1))->assertStatus(422)->assertJsonPath('message', __('The video is too small. Record it in HD (720p) or better.'));

        // Too long (one frame a second keeps the test quick).
        $this->sendInPieces($artwork, $this->makeVideo(1280, 720, ArtworkVideos::MAX_SECONDS + 5, 1))->assertStatus(422)
            ->assertJsonPath('message', __('The video is too long. Keep it under :minutes minutes.', ['minutes' => 3]));

        // Too big or the wrong kind, refused before anything is sent.
        $this->postJson("/artist/artworks/{$artwork->id}/video/uploads", ['size' => (ArtworkVideos::MAX_MB + 1) * 1024 * 1024, 'extension' => 'mp4', 'kind' => 'artwork'])
            ->assertStatus(422)->assertJsonValidationErrors('size');
        $this->postJson("/artist/artworks/{$artwork->id}/video/uploads", ['size' => 1000, 'extension' => 'avi', 'kind' => 'artwork'])
            ->assertStatus(422)->assertJsonValidationErrors('extension');
        $this->postJson("/artist/artworks/{$artwork->id}/video/uploads", ['size' => 1000, 'extension' => 'mp4', 'kind' => 'holiday'])
            ->assertStatus(422)->assertJsonValidationErrors('kind');

        $this->assertNull($artwork->fresh()->getFirstMedia('video'));
        $this->assertSame([], glob(storage_path('app/uploads/*.part')));
        Queue::assertNothingPushed();
    }

    public function test_pieces_must_arrive_in_order_and_only_from_the_owner(): void
    {
        $artist = $this->artist();
        $artwork = $this->draft($artist);
        $video = $this->makeVideo(1280, 720, 1);
        $piece = fn (int $from, int $length) => new UploadedFile(tap(tempnam(sys_get_temp_dir(), 'piece'), function ($p) use ($video, $from, $length) {
            $this->temp[] = $p;
            file_put_contents($p, substr(file_get_contents($video), $from, $length));
        }), 'chunk', 'application/octet-stream', null, true);

        $upload = $this->postJson("/artist/artworks/{$artwork->id}/video/uploads", ['size' => filesize($video), 'extension' => 'mp4', 'kind' => 'artwork'])->json('upload');
        $url = "/artist/artworks/{$artwork->id}/video/uploads/{$upload}";

        // A piece from the wrong place is refused and the browser told where to carry on.
        $this->post($url, ['offset' => 100, 'chunk' => $piece(100, 50)], ['Accept' => 'application/json'])
            ->assertStatus(409)->assertJsonPath('received', 0);
        // A piece of the wrong size (the whole file is one piece here) is refused.
        $this->post($url, ['offset' => 0, 'chunk' => $piece(0, 50)], ['Accept' => 'application/json'])->assertStatus(422);
        $this->getJson($url)->assertOk()->assertJsonPath('received', 0);

        // Another artist cannot see or add to this upload, nor start one on this artwork.
        $other = $this->artist();
        $this->actingAs($other->user);
        $this->getJson($url)->assertNotFound();
        $this->post($url, ['offset' => 0, 'chunk' => $piece(0, filesize($video))], ['Accept' => 'application/json'])->assertNotFound();
        $this->postJson("/artist/artworks/{$artwork->id}/video/uploads", ['size' => 1000, 'extension' => 'mp4', 'kind' => 'artwork'])->assertNotFound();
        $this->deleteJson("/artist/artworks/{$artwork->id}/video/1")->assertNotFound();
        $this->assertNull($artwork->fresh()->getFirstMedia('video'));

        // Starting a new upload cancels the artist's unfinished one.
        $this->actingAs($artist->user);
        $this->postJson("/artist/artworks/{$artwork->id}/video/uploads", ['size' => filesize($video), 'extension' => 'mp4', 'kind' => 'artwork'])->assertOk();
        $this->getJson($url)->assertNotFound();
        $this->assertFalse(Cache::has('video-upload:' . $upload));
        $this->assertCount(1, glob(storage_path('app/uploads/*.part')));
        @array_map('unlink', glob(storage_path('app/uploads/*.part')));
    }

    public function test_review_waits_for_the_video_and_locked_artworks_cannot_change_it(): void
    {
        Queue::fake();
        $artist = $this->artist();
        $artwork = $this->draft($artist);
        $image = UploadedFile::fake()->image('a.jpg', 1600, 2000);
        $this->post("/artist/artworks/{$artwork->id}/images", ['file' => $image])->assertSessionHasNoErrors();
        $photo = $artwork->fresh()->getFirstMedia('images');
        foreach (array_keys(Artwork::IMAGE_SIZES) as $size) {
            $photo->markAsConversionGenerated($size);
        }
        $photo->save();

        $this->sendInPieces($artwork, $this->makeVideo(1280, 720, 1))->assertOk();
        $this->post("/artist/artworks/{$artwork->id}/submit")
            ->assertSessionHasErrors(['submit' => __('Your video is still being prepared. Please try again in a few minutes.')]);

        $media = $artwork->fresh()->getFirstMedia('video');
        app(ArtworkVideos::class)->markFailed($media);
        $this->post("/artist/artworks/{$artwork->id}/submit")->assertSessionHasErrors('submit');

        app(ArtworkVideos::class)->process($media->fresh());
        $this->post("/artist/artworks/{$artwork->id}/submit")->assertSessionHasNoErrors();
        $this->assertSame(ArtworkStatus::PendingReview, $artwork->fresh()->status);

        // Under review: the video is locked.
        $this->postJson("/artist/artworks/{$artwork->id}/video/uploads", ['size' => 1000, 'extension' => 'mp4', 'kind' => 'artwork'])->assertForbidden();
        $this->deleteJson("/artist/artworks/{$artwork->id}/video/{$media->id}")->assertForbidden();
        $this->assertNotNull($artwork->fresh()->getFirstMedia('video'));
    }
    public function test_up_to_three_videos_one_of_each_kind_without_repeats(): void
    {
        Queue::fake();
        $artist = $this->artist();
        $artwork = $this->draft($artist);
        $first = $this->makeVideo(1280, 720, 1);

        $this->sendInPieces($artwork, $first, 'artwork')->assertOk();
        $this->sendInPieces($artwork, $this->makeVideo(1280, 720, 2), 'making')->assertOk();
        // The very same file again as another kind is refused.
        $this->sendInPieces($artwork, $first, 'packaging')->assertStatus(422)
            ->assertJsonPath('message', __('This video is already added. Each video should show something different.'));
        $this->sendInPieces($artwork, $this->makeVideo(1920, 1080, 1), 'packaging')->assertOk();

        $videos = $artwork->fresh()->getMedia('video');
        $this->assertSame(['artwork', 'making', 'packaging'], $videos->map(fn ($m) => ArtworkVideos::kind($m))->sort()->values()->all());

        // A new video of a kind replaces the old one of that kind (and its files).
        $old = $videos->first(fn ($m) => ArtworkVideos::kind($m) === 'making');
        app(ArtworkVideos::class)->process($old);
        $oldCopy = $old->fresh()->getCustomProperty('video')['file'];
        $this->sendInPieces($artwork, $this->makeVideo(1280, 720, 3), 'making')->assertOk();
        $this->assertNull(\Spatie\MediaLibrary\MediaCollections\Models\Media::find($old->id));
        Storage::disk('public')->assertMissing($old->id . '/conversions/' . $oldCopy);
        $this->assertCount(3, $artwork->fresh()->getMedia('video'));

        // The shop lists ready ones in a fixed order; removing one leaves the others.
        foreach ($artwork->fresh()->getMedia('video') as $media) {
            app(ArtworkVideos::class)->process($media);
        }
        $this->assertSame(['artwork', 'making', 'packaging'], array_column($artwork->fresh()->videos(), 'kind'));
        $packaging = $artwork->fresh()->getMedia('video')->first(fn ($m) => ArtworkVideos::kind($m) === 'packaging');
        $this->delete("/artist/artworks/{$artwork->id}/video/{$packaging->id}")->assertRedirect();
        $this->assertSame(['artwork', 'making'], array_column($artwork->fresh()->videos(), 'kind'));
        $this->assertTrue($artwork->fresh()->has_video);
    }
}
