<?php

namespace Tests\Feature;

use App\Enums\ArtworkStatus;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\Category;
use App\Models\Material;
use App\Services\ArtistAgreement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Artists adding and editing their own artworks (step 2.1). */
class ArtistArtworkTest extends TestCase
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
        $profile = ArtistProfile::factory()->approved()->create();
        app(ArtistAgreement::class)->accept($profile->user, $profile, $profile->display_name, request());

        return $profile;
    }

    private function details(array $overrides = []): array
    {
        $category = Category::firstOrCreate(['slug' => 'test-paintings'], ['name' => 'Paintings', 'is_active' => true]);

        return array_merge([
            'title_en' => 'Evening on the Padma',
            'title_bn' => 'পদ্মায় সন্ধ্যা',
            'description_en' => 'Watercolour of fishing boats on the river at sunset, painted on site.',
            'description_bn' => '',
            'story' => '',
            'category_id' => $category->id,
            'kind' => 'painting',
            'surface' => 'paper',
            'material_ids' => [],
            'year_created' => 2025,
            'width' => 40,
            'height' => 30,
            'depth' => null,
            'unit' => 'cm',
            'weight_kg' => null,
            'is_framed' => false,
            'is_fragile' => false,
            'ready_to_ship_days' => 3,
            'price' => 12000,
            'compare_at_price' => null,
        ], $overrides);
    }

    private function draft(ArtistProfile $artist): Artwork
    {
        $this->actingAs($artist->user)->post('/artist/artworks', $this->details())->assertSessionHasNoErrors();

        return Artwork::where('artist_profile_id', $artist->id)->latest('id')->firstOrFail();
    }

    /** A different picture each time (identical photos on one artwork are refused since step 2.2). */
    private function photo(int $width = 1600, int $height = 2000): UploadedFile
    {
        static $seed = 0;
        mt_srand(++$seed);
        $image = imagecreatetruecolor($width, $height);
        for ($i = 0; $i < 30; $i++) {
            $x = mt_rand(0, $width);
            $y = mt_rand(0, $height);
            imagefilledrectangle($image, $x, $y, $x + mt_rand(100, 600), $y + mt_rand(100, 600), imagecolorallocate($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)));
        }
        $path = tempnam(sys_get_temp_dir(), 'test') . '.jpg';
        imagejpeg($image, $path, 85);
        imagedestroy($image);

        return new UploadedFile($path, 'IMG_my-phone.jpg', 'image/jpeg', null, true);
    }

    public function test_an_artist_adds_a_draft_with_worked_out_size_and_only_their_own_fields()
    {
        $artist = $this->artist();
        $material = Material::create(['name' => 'Watercolor', 'name_bn' => 'জলরং', 'slug' => 'watercolor-test']);

        $this->actingAs($artist->user)->get('/artist/artworks/create')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('ArtistPanel/Artworks/Form')->where('artwork', null));

        $response = $this->post('/artist/artworks', $this->details([
            'material_ids' => [$material->id],
            // Fields a form must never set:
            'status' => 'approved', 'published_at' => now(), 'artist_profile_id' => 999, 'rating_avg' => 5, 'views_count' => 9999,
        ]));

        $artwork = Artwork::where('artist_profile_id', $artist->id)->firstOrFail();
        $response->assertRedirect(route('artist.artworks.edit', $artwork));
        $this->assertSame(ArtworkStatus::Draft, $artwork->status);
        $this->assertNull($artwork->published_at);
        $this->assertSame(0, (int) $artwork->views_count);
        $this->assertSame('landscape', $artwork->orientation);
        $this->assertSame('small', $artwork->size_class);
        $this->assertSame('evening-on-the-padma', $artwork->slug);
        $this->assertSame([$material->id], $artwork->materials->pluck('id')->all());
        $this->assertSame('12000.00', (string) $artwork->mainVariant->price);
        $this->assertSame(1, (int) $artwork->mainVariant->stock);
        $this->assertSame(0, Artwork::published()->count(), 'A draft is never in the shop.');
    }

    public function test_a_bangla_only_title_works_and_details_are_checked()
    {
        $artist = $this->artist();
        $this->actingAs($artist->user);

        $this->post('/artist/artworks', $this->details(['title_en' => '', 'title_bn' => '']))->assertSessionHasErrors('title_en');
        $this->post('/artist/artworks', $this->details(['description_en' => 'short']))->assertSessionHasErrors('description_en');
        $this->post('/artist/artworks', $this->details(['price' => 50]))->assertSessionHasErrors('price');
        $this->post('/artist/artworks', $this->details(['price' => '1200.50']))->assertSessionHasErrors('price');
        $this->post('/artist/artworks', $this->details(['compare_at_price' => 9000]))->assertSessionHasErrors('compare_at_price');
        $this->post('/artist/artworks', $this->details(['kind' => 'sculpture', 'depth' => null]))->assertSessionHasErrors('depth');
        $this->post('/artist/artworks', $this->details(['kind' => 'weapon']))->assertSessionHasErrors('kind');
        $this->post('/artist/artworks', $this->details(['year_created' => now()->year + 1]))->assertSessionHasErrors('year_created');
        $this->assertSame(0, Artwork::count());

        $this->post('/artist/artworks', $this->details(['title_en' => '', 'title_bn' => 'নদীর ধারে']))->assertSessionHasNoErrors();
        $artwork = Artwork::firstOrFail();
        $this->assertSame('নদীর ধারে', $artwork->title);
        $this->assertStringStartsWith('art-', $artwork->slug);
        $this->get("/artist/artworks/{$artwork->id}/edit")
            ->assertInertia(fn (Assert $page) => $page->where('artwork.title_en', '')->where('artwork.title_bn', 'নদীর ধারে'));
    }

    public function test_another_artists_work_is_a_404_everywhere()
    {
        $owner = $this->artist();
        $artwork = $this->draft($owner);
        $this->actingAs($owner->user)->post("/artist/artworks/{$artwork->id}/images", ['file' => $this->photo()])->assertSessionHasNoErrors();
        $media = $artwork->fresh()->getFirstMedia('images');

        $other = $this->artist();
        $this->actingAs($other->user);
        $this->get("/artist/artworks/{$artwork->id}/edit")->assertNotFound();
        $this->put("/artist/artworks/{$artwork->id}", $this->details(['title_en' => 'Mine now']))->assertNotFound();
        $this->post("/artist/artworks/{$artwork->id}/images", ['file' => $this->photo()])->assertNotFound();
        $this->delete("/artist/artworks/{$artwork->id}/images/{$media->id}")->assertNotFound();
        $this->post("/artist/artworks/{$artwork->id}/submit")->assertNotFound();
        $this->delete("/artist/artworks/{$artwork->id}")->assertNotFound();
        $this->get('/artist/artworks')->assertInertia(fn (Assert $page) => $page->where('counts.all', 0));

        // Another artwork's photo can't be removed through one's own artwork either.
        $mine = $this->draft($other);
        $this->delete("/artist/artworks/{$mine->id}/images/{$media->id}")->assertNotFound();
        $this->assertSame('Evening on the Padma', $artwork->fresh()->title);
        $this->assertCount(1, $artwork->fresh()->getMedia('images'));

        // Customers and guests can't reach the panel at all.
        $this->post('/logout');
        $this->get('/artist/artworks')->assertRedirect('/login');
    }

    public function test_photos_must_be_big_enough_and_are_limited_and_renamed()
    {
        $artist = $this->artist();
        $artwork = $this->draft($artist);
        $url = "/artist/artworks/{$artwork->id}/images";

        $this->post($url, ['file' => $this->photo(1200, 2000)])->assertSessionHasErrors('file');
        $this->post($url, ['file' => UploadedFile::fake()->create('art.pdf', 100, 'application/pdf')])->assertSessionHasErrors('file');
        $this->post($url, ['file' => UploadedFile::fake()->create('fake.jpg', 100, 'image/jpeg')])->assertSessionHasErrors('file');
        $this->assertCount(0, $artwork->fresh()->getMedia('images'));

        $this->post($url, ['file' => $this->photo()])->assertSessionHasNoErrors();
        $media = $artwork->fresh()->getFirstMedia('images');
        $this->assertSame('originals', $media->disk);
        $this->assertStringNotContainsString('my-phone', $media->file_name);
        $this->assertMatchesRegularExpression('/^[a-z0-9]{24}\.jpg$/', $media->file_name);

        for ($i = 1; $i < Artwork::MAX_IMAGES; $i++) {
            $this->post($url, ['file' => $this->photo(1500, 1500)])->assertSessionHasNoErrors();
        }
        $this->post($url, ['file' => $this->photo()])->assertSessionHasErrors('file');
        $this->assertCount(Artwork::MAX_IMAGES, $artwork->fresh()->getMedia('images'));

        // Choosing the main photo puts it first.
        $last = $artwork->fresh()->getMedia('images')->last();
        $this->post("{$url}/{$last->id}/main")->assertRedirect();
        $this->assertSame($last->id, $artwork->fresh()->getFirstMedia('images')->id);
    }

    public function test_sending_for_review_needs_a_photo_and_the_current_agreement_then_locks_the_details()
    {
        $artist = $this->artist();
        $artwork = $this->draft($artist);
        $submit = "/artist/artworks/{$artwork->id}/submit";

        $this->post($submit)->assertSessionHasErrors('submit');
        $this->assertSame(ArtworkStatus::Draft, $artwork->fresh()->status);

        $this->post("/artist/artworks/{$artwork->id}/images", ['file' => $this->photo()]);
        $this->post($submit)->assertRedirect(route('artist.artworks.index', ['tab' => 'review']));
        $artwork->refresh();
        $this->assertSame(ArtworkStatus::PendingReview, $artwork->status);
        $this->assertNotNull($artwork->submitted_at);
        $this->assertSame('© ' . $artist->display_name . ', 2025', $artwork->copyright_notice);
        $this->assertSame(0, Artwork::published()->count(), 'Waiting for review is not on sale.');

        // Locked while the team looks at it: no new details, photos, price or second send.
        $this->put("/artist/artworks/{$artwork->id}", $this->details(['title_en' => 'Swapped']))->assertForbidden();
        $this->post("/artist/artworks/{$artwork->id}/images", ['file' => $this->photo()])->assertSessionHasErrors('file');
        $this->delete("/artist/artworks/{$artwork->id}/images/{$artwork->getFirstMedia('images')->id}")->assertForbidden();
        $this->post($submit)->assertSessionHasErrors('submit');
        $this->delete("/artist/artworks/{$artwork->id}")->assertForbidden();
        $this->assertSame('Evening on the Padma', $artwork->fresh()->title);

        // Taking it back makes it a draft again.
        $this->post("/artist/artworks/{$artwork->id}/withdraw")->assertRedirect();
        $this->assertSame(ArtworkStatus::Draft, $artwork->fresh()->status);
        $this->assertNull($artwork->fresh()->submitted_at);

        // A changed agreement must be accepted first.
        \App\Models\AgreementAcceptance::where('artist_profile_id', $artist->id)->delete();
        $this->post($submit)->assertSessionHasErrors('submit');
        $this->assertSame(ArtworkStatus::Draft, $artwork->fresh()->status);
    }

    public function test_on_sale_only_the_price_changes_and_it_can_be_hidden_and_restored()
    {
        $artist = $this->artist();
        $artwork = $this->draft($artist);
        $artwork->forceFill(['status' => ArtworkStatus::Approved, 'reviewed_at' => now(), 'published_at' => now()])->save();
        $this->assertSame(1, Artwork::published()->count());

        // Details are ignored, only the price is taken.
        $this->put("/artist/artworks/{$artwork->id}", $this->details(['title_en' => 'Swapped', 'price' => 15000, 'compare_at_price' => 18000]))
            ->assertSessionHasNoErrors();
        $artwork->refresh();
        $this->assertSame('Evening on the Padma', $artwork->title);
        $this->assertSame('15000.00', (string) $artwork->mainVariant->price);
        $this->assertSame('18000.00', (string) $artwork->mainVariant->compare_at_price);
        $this->post("/artist/artworks/{$artwork->id}/images", ['file' => $this->photo()])->assertSessionHasErrors('file');
        $this->delete("/artist/artworks/{$artwork->id}")->assertForbidden();

        $this->post("/artist/artworks/{$artwork->id}/archive")->assertRedirect();
        $this->assertSame(0, Artwork::published()->count());
        $this->put("/artist/artworks/{$artwork->id}", ['price' => 1000])->assertForbidden();

        $this->post("/artist/artworks/{$artwork->id}/restore")->assertRedirect();
        $this->assertSame(1, Artwork::published()->count());
        $this->post("/artist/artworks/{$artwork->id}/restore")->assertStatus(409);
    }

    public function test_changes_requested_reopens_editing_and_rejected_work_can_be_deleted_with_its_photos()
    {
        $artist = $this->artist();
        $artwork = $this->draft($artist);
        $this->post("/artist/artworks/{$artwork->id}/images", ['file' => $this->photo()]);
        $artwork->forceFill(['status' => ArtworkStatus::ChangesRequested, 'rejection_reason' => 'Please add a photo in daylight.', 'reviewed_at' => now()])->save();

        $this->get("/artist/artworks/{$artwork->id}/edit")->assertInertia(fn (Assert $page) => $page
            ->where('artwork.editable', true)->where('artwork.reason', 'Please add a photo in daylight.'));
        $this->put("/artist/artworks/{$artwork->id}", $this->details(['title_en' => 'Evening on the Padma II']))->assertSessionHasNoErrors();
        $this->assertSame('Evening on the Padma II', $artwork->fresh()->title);
        // Reviewed once, so it is kept (not deletable) unless rejected.
        $this->delete("/artist/artworks/{$artwork->id}")->assertForbidden();

        $artwork->forceFill(['status' => ArtworkStatus::Rejected, 'rejection_reason' => 'Not original work.'])->save();
        $this->put("/artist/artworks/{$artwork->id}", $this->details())->assertForbidden();
        $path = $artwork->fresh()->getFirstMedia('images')->getPathRelativeToRoot();
        Storage::disk('originals')->assertExists($path);

        $this->delete("/artist/artworks/{$artwork->id}")->assertRedirect(route('artist.artworks.index'));
        $this->assertSoftDeleted($artwork);
        Storage::disk('originals')->assertMissing($path);
    }

    public function test_the_list_counts_by_status_and_the_earning_comes_from_the_server()
    {
        $artist = $this->artist();
        $this->draft($artist);
        $live = $this->draft($artist);
        $live->forceFill(['status' => ArtworkStatus::Approved, 'reviewed_at' => now(), 'published_at' => now()])->save();

        $this->get('/artist/artworks')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('ArtistPanel/Artworks/Index')
            ->where('counts.all', 2)->where('counts.draft', 1)->where('counts.live', 1)->where('counts.review', 0)
            ->has('artworks.data', 2)
            ->where('artworks.data.0.earning', fn ($earning) => (float) $earning === 10200.0));

        $this->get('/artist/artworks?tab=live')->assertInertia(fn (Assert $page) => $page->where('tab', 'live')->has('artworks.data', 1));
        $this->get('/artist/artworks?tab=nonsense')->assertInertia(fn (Assert $page) => $page->where('tab', 'all'));

        // 15% up to ৳1,00,000 and 10% above: 15,000 + 10,000 on ৳2,00,000.
        $this->getJson('/artist/artworks/earning?price=200000')->assertOk()
            ->assertJson(['commission' => '25000.00', 'earning' => '175000.00']);
        $this->getJson('/artist/artworks/earning?price=-5')->assertUnprocessable();
    }
}
