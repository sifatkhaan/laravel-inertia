<?php

namespace Tests\Feature;

use App\Enums\ArtworkStatus;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\Category;
use App\Services\ArtistAgreement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** 3D models and 360° photos for sculptures and crafts (step 2.4). */
class ArtworkObjectMediaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('originals');
    }

    private function artist(): ArtistProfile
    {
        $profile = ArtistProfile::factory()->approved()->create(['display_name' => 'Nila Rahman']);
        app(ArtistAgreement::class)->accept($profile->user, $profile, $profile->display_name, request());

        return $profile;
    }

    private function draft(ArtistProfile $artist, string $kind = 'sculpture'): Artwork
    {
        $category = Category::firstOrCreate(['slug' => 'test-sculpture'], ['name' => 'Sculpture', 'is_active' => true]);
        $this->actingAs($artist->user)->post('/artist/artworks', [
            'title_en' => 'Clay horse', 'description_en' => 'A terracotta horse from Bankura style, fired in a wood kiln.',
            'category_id' => $category->id, 'kind' => $kind, 'width' => 20, 'height' => 25, 'depth' => 10, 'unit' => 'cm',
            'ready_to_ship_days' => 3, 'price' => 8000,
        ])->assertSessionHasNoErrors();

        return Artwork::where('artist_profile_id', $artist->id)->latest('id')->firstOrFail();
    }

    /** A real (tiny) GLB: one triangle, with the maker's program and author notes inside. */
    private function glb(array $override = [], string $name = 'horse.glb'): UploadedFile
    {
        $bin = pack('g*', 0, 0, 0, 1, 0, 0, 0, 1, 0);
        $json = array_replace([
            'asset' => ['version' => '2.0', 'generator' => 'Blender 4.2 on Nila-PC', 'copyright' => 'Nila Rahman 01711000000'],
            'extras' => ['author' => 'nila@example.test', 'location' => 'Dhaka'],
            'buffers' => [['byteLength' => strlen($bin)]],
            'bufferViews' => [['buffer' => 0, 'byteOffset' => 0, 'byteLength' => strlen($bin)]],
            'accessors' => [['bufferView' => 0, 'componentType' => 5126, 'count' => 3, 'type' => 'VEC3', 'min' => [0, 0, 0], 'max' => [1, 1, 0]]],
            'meshes' => [['primitives' => [['attributes' => ['POSITION' => 0]]]]],
            'nodes' => [['mesh' => 0]],
            'scenes' => [['nodes' => [0]]],
            'scene' => 0,
        ], $override);
        $text = json_encode($json, JSON_UNESCAPED_SLASHES);
        $text .= str_repeat(' ', (4 - strlen($text) % 4) % 4);
        $body = pack('VV', strlen($text), 0x4E4F534A) . $text . pack('VV', strlen($bin), 0x004E4942) . $bin;
        $path = tempnam(sys_get_temp_dir(), 'glb');
        file_put_contents($path, pack('VVV', 0x46546C67, 2, 12 + strlen($body)) . $body);

        return new UploadedFile($path, $name, 'model/gltf-binary', null, true);
    }

    private function photo(int $seed, int $width = 1200, int $height = 1200): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 190, 170));
        imagefilledellipse($image, (int) ($width / 2 + 20 * sin($seed)), (int) ($height / 2), 400, 600, imagecolorallocate($image, 150, 70, 40));
        $path = tempnam(sys_get_temp_dir(), 'spin') . '.jpg';
        imagejpeg($image, $path, 85);

        return new UploadedFile($path, sprintf('IMG_%04d.jpg', $seed), 'image/jpeg', null, true);
    }

    public function test_a_glb_model_is_checked_kept_private_and_shown_as_a_cleaned_copy(): void
    {
        $artist = $this->artist();
        $artwork = $this->draft($artist);

        $this->post("/artist/artworks/{$artwork->id}/model", ['model' => $this->glb()])->assertSessionHasNoErrors();

        $artwork->refresh();
        $media = $artwork->getFirstMedia('model_3d');
        $this->assertSame('originals', $media->disk);
        $this->assertTrue($artwork->has_3d);
        $this->assertStringEndsWith('.glb', $artwork->modelUrl());

        // The public copy is a valid GLB without the maker's notes.
        $copy = Storage::disk('public')->get($media->id . '/conversions/' . $media->getCustomProperty('model'));
        $header = unpack('Vmagic/Vversion/Vlength', substr($copy, 0, 12));
        $this->assertSame([0x46546C67, 2, strlen($copy)], [$header['magic'], $header['version'], $header['length']]);
        $jsonLength = unpack('V', substr($copy, 12, 4))[1];
        $json = json_decode(substr($copy, 20, $jsonLength), true);
        $this->assertSame(['version' => '2.0', 'generator' => 'Borno Bilash'], $json['asset']);
        $this->assertArrayNotHasKey('extras', $json);
        $this->assertStringNotContainsString('01711000000', $copy);
        $this->assertStringNotContainsString('Nila-PC', $copy);
        $this->assertSame(pack('g*', 0, 0, 0, 1, 0, 0, 0, 1, 0), substr($copy, 20 + $jsonLength + 8));

        // A new model replaces the old one and its copy; removing it clears "has 3D".
        $oldCopy = $media->id . '/conversions/' . $media->getCustomProperty('model');
        $this->post("/artist/artworks/{$artwork->id}/model", ['model' => $this->glb()])->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing($oldCopy);
        $this->assertCount(1, $artwork->fresh()->getMedia('model_3d'));
        $this->delete("/artist/artworks/{$artwork->id}/model")->assertRedirect();
        $this->assertFalse($artwork->fresh()->has_3d);
        $this->assertNull($artwork->fresh()->modelUrl());
    }

    public function test_unsafe_or_broken_models_are_refused(): void
    {
        $artist = $this->artist();
        $artwork = $this->draft($artist);
        $url = "/artist/artworks/{$artwork->id}/model";

        // Points at a web address for its data.
        $this->post($url, ['model' => $this->glb(['buffers' => [['byteLength' => 36, 'uri' => 'http://127.0.0.1/secret.bin']]])])
            ->assertSessionHasErrors(['model' => __('This 3D model uses separate texture or data files. Export it as one GLB file with everything inside.')]);
        // A texture on the computer.
        $this->post($url, ['model' => $this->glb(['images' => [['uri' => '../../.env']]])])->assertSessionHasErrors('model');
        // Not a GLB at all, only named like one.
        $fake = tempnam(sys_get_temp_dir(), 'fake');
        file_put_contents($fake, str_repeat('not a model ', 100));
        $this->post($url, ['model' => new UploadedFile($fake, 'horse.glb', 'model/gltf-binary', null, true)])
            ->assertSessionHasErrors(['model' => __('This is not a 3D model we can show. Export it as a GLB file (binary glTF).')]);
        // A real GLB with a damaged length.
        $broken = $this->glb();
        file_put_contents($broken->getRealPath(), substr(file_get_contents($broken->getRealPath()), 0, -4));
        $this->post($url, ['model' => $broken])->assertSessionHasErrors('model');
        // A .gltf (can reference outside files).
        $this->post($url, ['model' => $this->glb([], 'horse.gltf')])->assertSessionHasErrors('model');

        $this->assertNull($artwork->fresh()->getFirstMedia('model_3d'));
        $this->assertFalse($artwork->fresh()->has_3d);
    }

    public function test_only_the_artist_and_only_for_objects_before_review(): void
    {
        $artist = $this->artist();
        $painting = $this->draft($artist, 'painting');
        $this->post("/artist/artworks/{$painting->id}/model", ['model' => $this->glb()])->assertForbidden();
        $this->post("/artist/artworks/{$painting->id}/spin", ['file' => $this->photo(1)])->assertForbidden();

        $sculpture = $this->draft($artist);
        $other = $this->artist();
        $this->actingAs($other->user)->post("/artist/artworks/{$sculpture->id}/model", ['model' => $this->glb()])->assertNotFound();
        $this->actingAs($other->user)->delete("/artist/artworks/{$sculpture->id}/spin")->assertNotFound();

        $sculpture->forceFill(['status' => ArtworkStatus::PendingReview])->save();
        $this->actingAs($artist->user)->post("/artist/artworks/{$sculpture->id}/model", ['model' => $this->glb()])->assertForbidden();
        $this->actingAs($artist->user)->post("/artist/artworks/{$sculpture->id}/spin", ['file' => $this->photo(1)])->assertForbidden();
        $this->assertCount(0, $sculpture->fresh()->getMedia('model_3d'));
    }

    public function test_360_photos_need_twelve_of_the_same_shape_and_hold_review_until_complete(): void
    {
        $artist = $this->artist();
        $artwork = $this->draft($artist);
        $this->post("/artist/artworks/{$artwork->id}/images", ['file' => UploadedFile::fake()->image('front.jpg', 1600, 2000)])->assertSessionHasNoErrors();
        $url = "/artist/artworks/{$artwork->id}/spin";

        for ($i = 1; $i <= 5; $i++) {
            $this->post($url, ['file' => $this->photo($i)])->assertSessionHasNoErrors();
        }
        // A different shape, or too small, is refused.
        $this->post($url, ['file' => $this->photo(6, 1200, 1600)])->assertSessionHasErrors('spin');
        $this->post($url, ['file' => $this->photo(6, 800, 800)])->assertSessionHasErrors('spin');

        // Five are not enough: no 360° view, and review waits.
        $this->assertSame([], $artwork->fresh()->spinFrames());
        $this->post("/artist/artworks/{$artwork->id}/submit")
            ->assertSessionHasErrors(['submit' => __('The 360° view needs at least :min photos. Add more, or remove them all.', ['min' => 12])]);

        for ($i = 6; $i <= 12; $i++) {
            $this->post($url, ['file' => $this->photo($i)])->assertSessionHasNoErrors();
        }
        $frames = $artwork->fresh()->spinFrames();
        $this->assertCount(12, $frames);
        $this->assertStringContainsString('/conversions/', $frames[0]);
        $first = $artwork->fresh()->getMedia('spin_360')->first();
        Storage::disk('originals')->assertExists($first->getPathRelativeToRoot());
        $this->assertStringNotContainsString('IMG_', $first->file_name);

        // Removing one leaves eleven: the view disappears until one more is added.
        $this->delete("{$url}/{$first->id}")->assertRedirect();
        $this->assertSame([], $artwork->fresh()->spinFrames());
        $this->post($url, ['file' => $this->photo(13)])->assertSessionHasNoErrors();

        $this->post("/artist/artworks/{$artwork->id}/submit")->assertSessionHasNoErrors();
        $this->assertSame(ArtworkStatus::PendingReview, $artwork->fresh()->status);

        // The shop gets the frames once approved.
        $artwork->fresh()->forceFill(['status' => ArtworkStatus::Approved, 'published_at' => now()])->save();
        $this->get("/items/{$artwork->id}")->assertOk()
            ->assertInertia(fn ($page) => $page->has('item.spin', 12)->where('item.model_url', null));
    }

    public function test_at_most_thirty_six_photos_and_remove_all(): void
    {
        $artist = $this->artist();
        $artwork = $this->draft($artist);
        // Quicker than uploading 36: add them straight to the library.
        for ($i = 1; $i <= 36; $i++) {
            $artwork->addMedia($this->photo($i, 1000, 1000)->getRealPath())->withCustomProperties(['width' => 1000, 'height' => 1000])
                ->toMediaCollection('spin_360');
        }

        $this->post("/artist/artworks/{$artwork->id}/spin", ['file' => $this->photo(37, 1000, 1000)])
            ->assertSessionHasErrors(['spin' => __('The 360° view takes up to :max photos.', ['max' => 36])]);

        $this->delete("/artist/artworks/{$artwork->id}/spin")->assertRedirect();
        $this->assertCount(0, $artwork->fresh()->getMedia('spin_360'));
    }
}
