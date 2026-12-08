<?php

namespace Tests\Feature;

use App\Enums\ArtworkStatus;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\Category;
use App\Services\ArtistAgreement;
use App\Services\ArtworkImages;
use App\Services\Watermark;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Photo cleaning, watermark, colour and copy detection (step 2.2). */
class ArtworkImageProcessingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('originals');
    }

    private function artist(string $name = 'Nila Rahman'): ArtistProfile
    {
        $profile = ArtistProfile::factory()->approved()->create(['display_name' => $name]);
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

    /** A real JPEG with a pattern (so fingerprints differ between pictures) and optional fake EXIF. */
    private function photo(int $seed = 1, int $width = 1600, int $height = 2000, string $name = 'IMG_1234.jpg', ?array $color = null): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        [$r, $g, $b] = $color ?? [40 * $seed % 256, 120, 200 - 30 * $seed % 200];
        imagefill($image, 0, 0, imagecolorallocate($image, $r, $g, $b));
        mt_srand($seed);
        for ($i = 0; $i < 40; $i++) {
            $x = mt_rand(0, $width);
            $y = mt_rand(0, $height);
            imagefilledrectangle($image, $x, $y, $x + mt_rand(100, 500), $y + mt_rand(100, 500), imagecolorallocate($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)));
        }
        $path = tempnam(sys_get_temp_dir(), 'test') . '.jpg';
        imagejpeg($image, $path, 90);
        imagedestroy($image);

        return new UploadedFile($path, $name, 'image/jpeg', null, true);
    }

    /** The same picture made smaller and saved again at lower quality, as a copier would. */
    private function resavedCopy(UploadedFile $file, int $width, int $height): UploadedFile
    {
        $source = imagecreatefromjpeg($file->getRealPath());
        $copy = imagecreatetruecolor($width, $height);
        imagecopyresampled($copy, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));
        $path = tempnam(sys_get_temp_dir(), 'copy') . '.jpg';
        imagejpeg($copy, $path, 70);

        return new UploadedFile($path, 'downloaded.jpg', 'image/jpeg', null, true);
    }

    /** Puts a minimal EXIF block (orientation + GPS tag + camera owner) into a JPEG, like a phone does. */
    private function withExif(UploadedFile $file, int $orientation): UploadedFile
    {
        $jpeg = file_get_contents($file->getRealPath());
        // TIFF header (little endian) with 2 IFD0 entries: Orientation (0x0112) and Artist (0x013B) "OWNER-SECRET".
        $text = "OWNER-SECRET\0";
        $ifd = pack('v', 2)
            . pack('vvVvv', 0x0112, 3, 1, $orientation, 0)
            . pack('vvVV', 0x013B, 2, strlen($text), 8 + 2 + 24 + 4)
            . pack('V', 0);
        $tiff = "II*\0" . pack('V', 8) . $ifd . $text;
        $app1 = "Exif\0\0" . $tiff;
        $segment = "\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1;
        file_put_contents($file->getRealPath(), substr($jpeg, 0, 2) . $segment . substr($jpeg, 2));

        return $file;
    }

    public function test_photos_are_turned_upright_and_stored_without_metadata()
    {
        $artist = $this->artist();
        $artwork = $this->draft($artist);
        // A 1600×2000 photo the phone marked "turn 90° clockwise": it should be stored as 2000×1600.
        $upload = $this->withExif($this->photo(1, 1600, 2000), 6);
        $this->assertStringContainsString('OWNER-SECRET', file_get_contents($upload->getRealPath()));

        $this->post("/artist/artworks/{$artwork->id}/images", ['file' => $upload])->assertSessionHasNoErrors();

        $media = $artwork->fresh()->getFirstMedia('images');
        $stored = Storage::disk('originals')->get($media->getPathRelativeToRoot());
        $this->assertStringNotContainsString('OWNER-SECRET', $stored);
        $this->assertStringNotContainsString('Exif', substr($stored, 0, 64));
        [$width, $height] = getimagesizefromstring($stored);
        $this->assertSame([2000, 1600], [$width, $height]);
    }

    public function test_sizes_are_made_with_the_large_one_watermarked()
    {
        $artist = $this->artist('সিফাত খান');
        $artwork = $this->draft($artist);
        $this->post("/artist/artworks/{$artwork->id}/images", ['file' => $this->photo()])->assertSessionHasNoErrors();

        $media = $artwork->fresh()->getFirstMedia('images');
        foreach (Artwork::IMAGE_SIZES as $size => $px) {
            $this->assertTrue($media->hasGeneratedConversion($size), "$size made");
            [$w, $h] = getimagesizefromstring(Storage::disk('public')->get($media->getPathRelativeToRoot($size)));
            $this->assertSame($px, max($w, $h), "$size is {$px}px");
        }
        // Never bigger than 1600px in public.
        $this->assertLessThanOrEqual(1600, max(Artwork::IMAGE_SIZES));

        $mark = app(Watermark::class);
        $this->assertSame('Sifat Khan', $mark->latinName('সিফাত খান'));
        $this->assertFileExists($mark->pathFor($artist));
        $this->assertSame(['large'], Artwork::WATERMARKED);
    }

    public function test_colour_and_fingerprint_go_on_the_artwork()
    {
        $artist = $this->artist();
        $artwork = $this->draft($artist);
        $this->post("/artist/artworks/{$artwork->id}/images", ['file' => $this->photo(3, color: [30, 70, 200])]);

        $artwork->refresh();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $artwork->perceptual_hash);
        $this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', $artwork->dominant_color);
        $this->assertSame(1, DB::table('image_fingerprints')->where('artwork_id', $artwork->id)->count());

        $this->assertSame('blue', ArtworkImages::family(30, 70, 200));
        $this->assertSame('red', ArtworkImages::family(200, 30, 40));
        $this->assertSame('green', ArtworkImages::family(40, 160, 60));
        $this->assertSame('white', ArtworkImages::family(250, 250, 248));
        $this->assertSame('black', ArtworkImages::family(10, 10, 12));
        $this->assertSame('grey', ArtworkImages::family(128, 128, 130));
        $this->assertSame(0, ArtworkImages::distance('00ff00ff00ff00ff', '00ff00ff00ff00ff'));
        $this->assertSame(64, ArtworkImages::distance('0000000000000000', 'ffffffffffffffff'));
    }

    public function test_copies_of_other_work_are_flagged_for_review_and_the_same_photo_twice_is_refused()
    {
        $original = $this->artist('Original Artist');
        $first = $this->draft($original);
        $this->post("/artist/artworks/{$first->id}/images", ['file' => $this->photo(7)])->assertSessionHasNoErrors();

        // Same photo on the same artwork again: refused.
        $this->post("/artist/artworks/{$first->id}/images", ['file' => $this->photo(7)])->assertSessionHasErrors('file');
        $this->assertCount(1, $first->fresh()->getMedia('images'));

        // Someone else uploads a smaller, re-saved copy: accepted (no hint to the uploader), but flagged.
        $copier = $this->artist('Copier');
        $second = $this->draft($copier);
        $this->post("/artist/artworks/{$second->id}/images", ['file' => $this->resavedCopy($this->photo(7), 1500, 1875)])
            ->assertSessionHasNoErrors();

        $similar = $second->fresh()->getFirstMedia('images')->getCustomProperty('similar');
        $this->assertSame($first->id, $similar[0]['artwork_id']);
        $this->assertSame($original->id, $similar[0]['artist_profile_id']);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'security', 'description' => 'possible copy', 'subject_id' => $second->id]);

        // A different picture is not flagged.
        $third = $this->draft($copier);
        $this->post("/artist/artworks/{$third->id}/images", ['file' => $this->photo(99)]);
        $this->assertSame([], $third->fresh()->getFirstMedia('images')->getCustomProperty('similar'));

        // The edit page never shows the uploader any of this.
        $this->get("/artist/artworks/{$second->id}/edit")->assertDontSee('similar')->assertDontSee('Original Artist');
    }

    public function test_review_waits_until_every_size_is_ready()
    {
        $artist = $this->artist();
        $artwork = $this->draft($artist);
        $this->post("/artist/artworks/{$artwork->id}/images", ['file' => $this->photo()]);

        // Pretend the queue has not made the large copy yet.
        $media = $artwork->fresh()->getFirstMedia('images');
        $media->markAsConversionNotGenerated('large')->save();

        $this->post("/artist/artworks/{$artwork->id}/submit")->assertSessionHasErrors('submit');
        $this->assertSame(ArtworkStatus::Draft, $artwork->fresh()->status);

        $media->markAsConversionGenerated('large')->save();
        $this->post("/artist/artworks/{$artwork->id}/submit")->assertSessionHasNoErrors();
        $this->assertSame(ArtworkStatus::PendingReview, $artwork->fresh()->status);
    }

    public function test_removing_or_reordering_photos_updates_the_artwork_facts_and_fingerprints()
    {
        $artist = $this->artist();
        $artwork = $this->draft($artist);
        $this->post("/artist/artworks/{$artwork->id}/images", ['file' => $this->photo(11)]);
        $this->post("/artist/artworks/{$artwork->id}/images", ['file' => $this->photo(12)]);
        [$a, $b] = $artwork->fresh()->getMedia('images')->all();
        $hashA = $artwork->fresh()->perceptual_hash;

        $this->post("/artist/artworks/{$artwork->id}/images/{$b->id}/main");
        $this->assertNotSame($hashA, $artwork->fresh()->perceptual_hash);

        $this->delete("/artist/artworks/{$artwork->id}/images/{$b->id}");
        $this->assertSame($hashA, $artwork->fresh()->perceptual_hash);
        $this->assertSame(0, DB::table('image_fingerprints')->where('media_id', $b->id)->count());
    }
}
