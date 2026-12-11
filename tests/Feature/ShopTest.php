<?php

namespace Tests\Feature;

use App\Enums\ArtistStatus;
use App\Enums\ArtworkStatus;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\Category;
use App\Models\Material;
use App\Models\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** The shop list with filters and sorting (step 2.6). */
class ShopTest extends TestCase
{
    use RefreshDatabase;

    private ArtistProfile $nila;

    private ArtistProfile $rafi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->nila = ArtistProfile::factory()->approved()->create(['display_name' => 'Nila Rahman', 'slug' => 'nila-rahman', 'district' => 'Sylhet']);
        $this->rafi = ArtistProfile::factory()->approved()->create(['display_name' => 'Rafi Ahmed', 'slug' => 'rafi-ahmed', 'district' => 'Khulna']);
    }

    private function artwork(string $title, array $attrs = [], array $variant = [], ?ArtistProfile $artist = null): Artwork
    {
        $artwork = Artwork::factory()->published()->create(array_merge([
            'title' => $title, 'artist_profile_id' => ($artist ?? $this->nila)->id, 'size_class' => 'small', 'color_family' => 'blue',
        ], $attrs));
        ArtworkVariant::factory()->create(array_merge(['artwork_id' => $artwork->id, 'price' => 1000, 'stock' => 1, 'is_active' => true], $variant));

        return $artwork;
    }

    /** Titles on the page, in order. */
    private function titles(string $url): array
    {
        $titles = [];
        $this->get($url)->assertOk()->assertInertia(function ($page) use (&$titles) {
            $page->component('Shop');
            $titles = array_column($page->toArray()['props']['items']['data'], 'title');
        });

        return $titles;
    }

    public function test_the_shop_lists_only_published_work_by_approved_artists(): void
    {
        $this->artwork('On sale');
        $this->artwork('Draft', ['status' => ArtworkStatus::Draft, 'published_at' => null]);
        $this->artwork('Waiting', ['status' => ArtworkStatus::PendingReview, 'published_at' => null]);
        $suspended = ArtistProfile::factory()->approved()->create(['status' => ArtistStatus::Suspended]);
        $this->artwork('By suspended artist', [], [], $suspended);
        $this->artwork('Nothing to buy', [], ['is_active' => false]);

        $this->assertSame(['On sale'], $this->titles('/shop'));
        // Filters can't widen it.
        $this->assertSame(['On sale'], $this->titles('/shop?artist=' . $suspended->slug . ',nila-rahman&available=sold&available=in_stock'));
    }

    public function test_each_filter_narrows_the_list(): void
    {
        $watercolor = Material::create(['name' => 'Watercolor', 'slug' => 'watercolor']);
        $folk = Tag::where('slug', 'folk')->firstOrFail(); // the starting lists come with the migration
        $river = Tag::where('slug', 'river')->firstOrFail();

        $a = $this->artwork('Boat song', ['kind' => 'painting', 'size_class' => 'large', 'orientation' => 'landscape', 'color_family' => 'blue',
            'is_framed' => true, 'ready_to_ship_days' => 2, 'rating_avg' => 4.5, 'rating_count' => 3], ['price' => 25000, 'compare_at_price' => 30000]);
        $a->materials()->attach($watercolor);
        $a->tags()->attach([$folk->id, $river->id]);
        $this->artwork('Clay horse', ['kind' => 'sculpture', 'size_class' => 'medium', 'orientation' => 'square', 'color_family' => 'brown',
            'ready_to_ship_days' => 10], ['price' => 4000, 'stock' => 0], $this->rafi);

        $one = fn (string $query) => $this->titles('/shop?' . $query);
        $this->assertSame(['Boat song'], $one('kind=painting'));
        $this->assertSame(['Clay horse'], $one('kind=sculpture,craft'));
        $this->assertSame(['Boat song'], $one('material=watercolor'));
        $this->assertSame(['Boat song'], $one('style=folk'));
        $this->assertSame(['Boat song'], $one('subject=river'));
        $this->assertSame(['Clay horse'], $one('size=medium'));
        $this->assertSame(['Clay horse'], $one('orientation=square'));
        $this->assertSame(['Clay horse'], $one('color=brown'));
        $this->assertSame(['Clay horse'], $one('artist=rafi-ahmed'));
        $this->assertSame(['Boat song'], $one('district=Sylhet'));
        $this->assertSame(['Boat song'], $one('framed=yes'));
        $this->assertSame(['Clay horse'], $one('available=sold'));
        $this->assertSame(['Boat song'], $one('available=in_stock'));
        $this->assertSame(['Boat song'], $one('sale=1'));
        $this->assertSame(['Boat song'], $one('rating=4'));
        $this->assertSame(['Boat song'], $one('ship=3'));
        $this->assertSame(['Clay horse'], $one('price_max=5000'));
        $this->assertSame(['Boat song'], $one('price_min=20000&price_max=26000'));
        $this->assertSame([], $one('kind=painting&artist=rafi-ahmed'));
        $this->assertSame([], $one('edition=print'));

        // Unknown or odd values are ignored, not errors.
        $this->assertCount(2, $one("kind=dragon&color=chartreuse&ship=99&rating=5&sort=evil&price_min=-5&district=Mars&artist=Robert'); DROP TABLE artworks;--"));
        $this->get('/shop?kind[]=painting&color[a]=blue')->assertOk();
        $this->assertSame(2, Artwork::count());
    }

    public function test_sorting(): void
    {
        $this->artwork('Old cheap', ['published_at' => now()->subDays(3), 'sold_count' => 1], ['price' => 500]);
        $this->artwork('New dear', ['published_at' => now(), 'rating_avg' => 5, 'rating_count' => 2], ['price' => 9000]);
        $this->artwork('Mid', ['published_at' => now()->subDay(), 'sold_count' => 9], ['price' => 3000]);

        $this->assertSame(['New dear', 'Mid', 'Old cheap'], $this->titles('/shop'));
        $this->assertSame(['Old cheap', 'Mid', 'New dear'], $this->titles('/shop?sort=price_asc'));
        $this->assertSame(['New dear', 'Mid', 'Old cheap'], $this->titles('/shop?sort=price_desc'));
        $this->assertSame(['Mid', 'Old cheap', 'New dear'], $this->titles('/shop?sort=popular'));
        $this->assertSame('New dear', $this->titles('/shop?sort=rating')[0]);
    }

    public function test_the_filter_panel_offers_only_what_is_there_with_counts(): void
    {
        Cache::flush();
        $paintings = Category::create(['name' => 'Paintings', 'slug' => 'paintings']);
        $crafts = Category::create(['name' => 'Crafts', 'slug' => 'crafts']);
        $this->artwork('A', ['category_id' => $paintings->id, 'color_family' => 'red'], ['price' => 1250]);
        $this->artwork('B', ['category_id' => $paintings->id, 'color_family' => 'red'], ['price' => 7980], $this->rafi);
        $this->artwork('C', ['category_id' => $crafts->id, 'kind' => 'craft', 'color_family' => 'green']);

        $this->get('/shop?category=paintings&color=red')->assertOk()->assertInertia(fn ($page) => $page->component('Shop')
            ->where('category.id', $paintings->id)
            ->where('filters', ['color' => ['red']])
            ->where('options.color', [['value' => 'red', 'count' => 2]])
            ->where('options.kind', [['value' => 'painting', 'count' => 2]])
            ->where('options.artist.0.value', 'nila-rahman')
            ->where('options.price', ['min' => 1200, 'max' => 8000])
            ->has('items.data', 2));

        $this->get('/shop?category=crafts')->assertInertia(fn ($page) => $page->has('items.data', 1)->where('options.color.0.value', 'green'));
        Category::whereKey($crafts->id)->update(['is_active' => false]);
        $this->get('/shop?category=crafts')->assertNotFound();
    }

    public function test_old_collection_addresses_move_to_the_shop_filter(): void
    {
        $paintings = Category::create(['name' => 'Paintings', 'slug' => 'paintings']);
        $oil = Category::create(['name' => 'Oil', 'slug' => 'oil', 'parent_id' => $paintings->id]);
        $this->get("/category/{$paintings->id}")->assertStatus(301)->assertRedirect('/shop?category=paintings');
        $this->get("/category/{$paintings->id}?subcategory_id={$oil->id}&color=red")->assertStatus(301)->assertRedirect('/shop?category=paintings&sub=oil&color=red');
        $this->get('/category/999')->assertNotFound();
    }

    public function test_artists_can_tag_style_and_subject_within_limits(): void
    {
        $profile = ArtistProfile::factory()->approved()->create();
        $profile->user->assignRole(\App\Enums\Role::Artist->value);
        $category = Category::create(['name' => 'Paintings', 'slug' => 'paintings']);
        $styles = Tag::whereIn('slug', ['folk', 'abstract', 'minimal'])->get();
        $subject = Tag::where('slug', 'river')->firstOrFail();
        $base = [
            'title_en' => 'River song', 'description_en' => 'A long enough description of the river at dusk.',
            'category_id' => $category->id, 'kind' => 'painting', 'width' => 40, 'height' => 30, 'unit' => 'cm', 'ready_to_ship_days' => 3, 'price' => 5000,
        ];

        $this->actingAs($profile->user);
        $this->post('/artist/artworks', $base + ['style_ids' => $styles->pluck('id')->all()])->assertSessionHasErrors('style_ids');
        $this->post('/artist/artworks', $base + ['style_ids' => [$subject->id]])->assertSessionHasErrors('style_ids.0'); // a subject is not a style
        $this->post('/artist/artworks', $base + ['style_ids' => [$styles[0]->id], 'subject_ids' => [$subject->id]])->assertSessionHasNoErrors();

        $artwork = Artwork::where('artist_profile_id', $profile->id)->firstOrFail();
        $this->assertEqualsCanonicalizing([$styles[0]->id, $subject->id], $artwork->tags()->pluck('tags.id')->all());
        $this->get("/artist/artworks/{$artwork->id}/edit")
            ->assertInertia(fn ($page) => $page->where('artwork.style_ids', [$styles[0]->id])->where('artwork.subject_ids', [$subject->id])->has('styles', Tag::where('type', 'style')->count()));
    }
}
