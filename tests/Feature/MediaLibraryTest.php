<?php

namespace Tests\Feature;

use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\Conversions\Jobs\PerformConversionsJob;
use Tests\TestCase;

class MediaLibraryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('originals');
    }

    /** A real 2400x1600 JPEG, so the resize sizes can be checked. */
    private function photo(string $name = 'painting.jpg', int $width = 2400, int $height = 1600): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, $width, $height, imagecolorallocate($image, 120, 160, 90));
        ob_start();
        imagejpeg($image, null, 90);
        $bytes = ob_get_clean();

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    public function test_original_is_private_and_webp_sizes_are_public()
    {
        $artwork = Artwork::factory()->published()->create();
        $media = $artwork->addMedia($this->photo())->toMediaCollection('images');

        Storage::disk('originals')->assertExists($media->getPathRelativeToRoot());
        Storage::disk('public')->assertMissing($media->getPathRelativeToRoot());

        foreach (Artwork::IMAGE_SIZES as $name => $longestSide) {
            $path = $media->getPathRelativeToRoot($name);
            $this->assertStringEndsWith('.webp', $path);
            Storage::disk('public')->assertExists($path);

            [$width, $height] = getimagesize(Storage::disk('public')->path($path));
            $this->assertSame($longestSide, $width, "{$name} width");
            $this->assertSame((int) round($longestSide * 1600 / 2400), $height, "{$name} height");
        }

        $this->assertStringContainsString('/storage/', $artwork->imageUrl('large'));
    }

    public function test_small_images_are_not_enlarged()
    {
        $artwork = Artwork::factory()->create();
        $media = $artwork->addMedia($this->photo('small.jpg', 300, 200))->toMediaCollection('images');

        [$width] = getimagesize(Storage::disk('public')->path($media->getPathRelativeToRoot('large')));
        $this->assertSame(300, $width);
    }

    public function test_conversions_are_queued_and_pages_show_a_placeholder_until_ready()
    {
        config(['queue.default' => 'database']);
        Queue::fake();

        $artwork = Artwork::factory()->published()->create();
        ArtworkVariant::factory()->create(['artwork_id' => $artwork->id]);
        $artwork->addMedia($this->photo())->toMediaCollection('images');

        Queue::assertPushed(PerformConversionsJob::class);
        $this->assertNull($artwork->fresh()->imageUrl());
        $this->get("/items/{$artwork->id}")->assertOk()->assertSee('&quot;image_url&quot;:null', false);
    }

    public function test_image_url_falls_back_to_the_nearest_ready_size()
    {
        $artwork = Artwork::factory()->create();
        $media = $artwork->addMedia($this->photo())->toMediaCollection('images');
        $media->refresh()->markAsConversionNotGenerated('large')->markAsConversionNotGenerated('medium')->save();
        $artwork->refresh();

        $this->assertStringContainsString('thumb', $artwork->imageUrl('large'));
    }

    public function test_only_images_are_accepted_in_the_gallery()
    {
        $this->expectException(\Spatie\MediaLibrary\MediaCollections\Exceptions\FileUnacceptableForCollection::class);

        Artwork::factory()->create()
            ->addMedia(UploadedFile::fake()->createWithContent('notes.txt', 'hello'))
            ->toMediaCollection('images');
    }

    public function test_product_page_shares_gallery_and_hides_original_paths()
    {
        $artwork = Artwork::factory()->published()->create();
        ArtworkVariant::factory()->create(['artwork_id' => $artwork->id]);
        $artwork->addMedia($this->photo('one.jpg'))->toMediaCollection('images');
        $artwork->addMedia($this->photo('two.jpg'))->toMediaCollection('images');

        $page = $this->get("/items/{$artwork->id}")->assertOk();
        $props = $page->viewData('page')['props']['item'];

        $this->assertCount(2, $props['gallery']);
        $this->assertStringContainsString('.webp', $props['gallery'][1]['large']);
        $this->assertStringNotContainsString('originals', json_encode($props));
    }

    public function test_deleting_an_artwork_for_good_removes_its_files()
    {
        $artwork = Artwork::factory()->create();
        $media = $artwork->addMedia($this->photo())->toMediaCollection('images');
        $original = $media->getPathRelativeToRoot();

        $artwork->delete(); // soft delete keeps files
        Storage::disk('originals')->assertExists($original);

        $artwork->forceDelete();
        Storage::disk('originals')->assertMissing($original);
        Storage::disk('public')->assertMissing($media->getPathRelativeToRoot('thumb'));
    }

    public function test_user_avatar_gets_a_square_thumbnail()
    {
        $user = User::factory()->create(['image' => null]);
        $this->assertNull($user->avatarUrl());

        $user->addMedia($this->photo('me.jpg', 800, 600))->toMediaCollection('avatar');
        $media = $user->fresh()->getFirstMedia('avatar');

        [$width, $height] = getimagesize(Storage::disk('public')->path($media->getPathRelativeToRoot('thumb')));
        $this->assertSame([256, 256], [$width, $height]);
        $this->assertNotNull($user->fresh()->avatarUrl());
    }
}
