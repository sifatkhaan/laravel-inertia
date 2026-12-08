<?php

namespace Tests\Feature;

use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('originals');
    }

    private function artwork(string $title, bool $published = true, bool $withImage = true): Artwork
    {
        $artwork = ($published ? Artwork::factory()->published() : Artwork::factory())->create(['title' => $title]);
        ArtworkVariant::factory()->create(['artwork_id' => $artwork->id, 'price' => 250000, 'stock' => 1]);

        if ($withImage) {
            $image = imagecreatetruecolor(800, 600);
            ob_start();
            imagejpeg($image);
            $artwork->addMedia(UploadedFile::fake()->createWithContent('art.jpg', ob_get_clean()))->toMediaCollection('images');
        }

        return $artwork;
    }

    public function test_home_shows_published_artworks_with_the_newest_image_as_hero()
    {
        $this->artwork('Older')->forceFill(['published_at' => now()->subDay()])->save();
        $this->artwork('Newest');
        $this->artwork('Hidden draft', published: false);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->where('hero.title', 'Newest')
            ->where('hero.artist.display_name', fn ($name) => filled($name))
            ->has('artworks', 1)
            ->where('artworks.0.title', 'Older')
            ->where('artworks.0.price', fn ($price) => (float) $price === 250000.0)
        );
    }

    public function test_artwork_without_a_ready_image_is_not_the_hero()
    {
        $this->artwork('No image yet', withImage: false);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('hero', null)
            ->where('artworks.0.title', 'No image yet')
        );
    }

    public function test_home_works_with_no_artworks()
    {
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('hero', null)
            ->has('artworks', 0)
        );
    }

    public function test_design_system_page_is_for_staff_only()
    {
        $this->actingAs(User::factory()->admin()->create())->get('/admin/design')
            ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Admin/DesignSystem'));

        $this->actingAs(User::factory()->customer()->create())->get('/admin/design')->assertRedirect(route('index'));
    }
}
