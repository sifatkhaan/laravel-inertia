<?php

namespace Tests\Feature;

use App\Enums\ArtworkStatus;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\Category;
use App\Models\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Search, artwork addresses, head tags, sitemap and robots.txt (step 2.8). */
class SearchAndSeoTest extends TestCase
{
    use RefreshDatabase;

    private function artwork(string $title, array $attrs = [], ?ArtistProfile $artist = null): Artwork
    {
        $artwork = Artwork::factory()->published()->create(['title' => $title] + $attrs
            + ($artist ? ['artist_profile_id' => $artist->id] : []));
        ArtworkVariant::factory()->create(['artwork_id' => $artwork->id, 'price' => 4200, 'stock' => 1, 'is_active' => true]);

        return $artwork;
    }

    private function titles(string $url): array
    {
        $titles = [];
        $this->get($url)->assertOk()->assertInertia(function ($page) use (&$titles) {
            $titles = array_column($page->toArray()['props']['items']['data'], 'title');
        });
        sort($titles);

        return $titles;
    }

    /** Titles in the order the page shows them. */
    private function inOrder(string $url): array
    {
        $titles = [];
        $this->get($url)->assertOk()->assertInertia(function ($page) use (&$titles) {
            $titles = array_column($page->toArray()['props']['items']['data'], 'title');
        });

        return $titles;
    }

    public function test_search_finds_words_in_titles_artists_and_tags_in_both_languages(): void
    {
        $nila = ArtistProfile::factory()->approved()->create(['display_name' => 'Nila Rahman']);
        $this->artwork('River at dusk', ['title_bn' => 'সন্ধ্যার নদী'], $nila);
        $boat = $this->artwork('Boat song', ['description' => 'Fishing boats on the Padma.']);
        $boat->tags()->attach(Tag::where('slug', 'village')->firstOrFail());
        $this->artwork('Hidden river', ['status' => ArtworkStatus::Draft, 'published_at' => null]);

        $this->assertSame(['সন্ধ্যার নদী'], $this->titles('/shop?q=river'));
        $this->assertSame(['সন্ধ্যার নদী'], $this->titles('/shop?q=' . urlencode('নদী')));
        $this->assertSame(['সন্ধ্যার নদী'], $this->titles('/shop?q=nila'));
        $this->assertSame(['Boat song'], $this->titles('/shop?q=padma'));
        $this->assertSame(['Boat song'], $this->titles('/shop?q=' . urlencode('গ্রামবাংলা'))); // a subject's Bangla name
        $this->assertSame([], $this->titles('/shop?q=river+padma')); // every word must match
        // % and _ are plain characters, not wildcards; odd input is ignored.
        $this->assertSame([], $this->titles('/shop?q=%25'));
        $this->assertSame([], $this->titles('/shop?q=_'));
        $this->get('/shop?q[]=river')->assertOk();
        $this->get('/shop?q=' . str_repeat('a', 5000))->assertOk()
            ->assertInertia(fn ($page) => $page->where('filters.q', str_repeat('a', 80)));
        // Search results are not for search engines.
        $this->get('/shop?q=river')->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    }

    public function test_search_results_put_the_best_match_first(): void
    {
        $this->artwork('Morning light', ['description' => 'A river at dawn.', 'published_at' => now()]);
        $this->artwork('Riverbank', ['published_at' => now()->subDays(3)]);
        $this->artwork('The old river', ['published_at' => now()->subDays(2)]);
        $sold = $this->artwork('River song', ['published_at' => now()->subDay()]);
        $sold->variants()->update(['stock' => 0]);

        // Title starts with the word, then contains it, then other matches; sold work last.
        $this->assertSame(['Riverbank', 'The old river', 'Morning light', 'River song'], $this->inOrder('/shop?q=river'));

        // Another order can still be chosen; "relevance" without a search falls back to newest.
        $this->assertSame(['Morning light', 'River song', 'The old river', 'Riverbank'], $this->inOrder('/shop?q=river&sort=newest'));
        $this->get('/shop?sort=relevance')->assertOk()->assertInertia(fn ($page) => $page->missing('filters.sort'));
    }

    public function test_the_search_box_suggests_artworks_artists_and_collections(): void
    {
        $nila = ArtistProfile::factory()->approved()->create(['display_name' => 'Nila Rahman', 'slug' => 'nila-rahman']);
        $this->artwork('River at dusk', ['slug' => 'river-at-dusk'], $nila);
        $this->artwork('Secret river', ['status' => ArtworkStatus::Draft, 'published_at' => null], $nila);
        Category::create(['name' => 'River scenes', 'slug' => 'river-scenes']);
        Category::create(['name' => 'River hidden', 'slug' => 'river-hidden', 'is_active' => false]);
        ArtistProfile::factory()->create(['display_name' => 'Nilam Waiting', 'slug' => 'nilam-waiting']); // not approved

        $this->getJson('/search/suggest?q=river')->assertOk()
            ->assertJsonCount(1, 'artworks')
            ->assertJsonPath('artworks.0.url', '/art/river-at-dusk')
            ->assertJsonPath('artworks.0.artist', 'Nila Rahman')
            ->assertJsonPath('artworks.0.sold_out', false)
            ->assertJsonCount(1, 'categories')
            ->assertJsonPath('categories.0.url', fn ($url) => str_starts_with($url, '/shop?category='));

        $this->getJson('/search/suggest?q=nil')->assertJsonCount(1, 'artists')
            ->assertJsonPath('artists.0', ['name' => 'Nila Rahman', 'url' => '/artists/nila-rahman', 'count' => 1]);

        // Too short, odd or wildcard input gives nothing (and no error).
        foreach (['r', '', '%', '__', str_repeat('%', 200)] as $q) {
            $this->getJson('/search/suggest?q=' . urlencode($q))->assertOk()
                ->assertExactJson(['artworks' => [], 'artists' => [], 'categories' => []]);
        }
        $this->getJson('/search/suggest?q[]=river')->assertOk()->assertJsonCount(0, 'artworks');
        // Nothing private leaks out: only the fields the box needs.
        $this->assertSame(['title', 'artist', 'url', 'image', 'price', 'sold_out'],
            array_keys($this->getJson('/search/suggest?q=dusk')->json('artworks.0')));
    }

    public function test_artworks_live_at_their_slug_and_old_links_move_there(): void
    {
        $artwork = $this->artwork('Tree root', ['slug' => 'tree-root']);
        $draft = $this->artwork('Secret', ['slug' => 'secret-work', 'status' => ArtworkStatus::Draft, 'published_at' => null]);

        $this->get("/items/{$artwork->id}")->assertStatus(301)->assertRedirect('/art/tree-root');
        $this->get('/art/tree-root')->assertOk()->assertInertia(fn ($page) => $page->component('ItemShow')->where('item.url', '/art/tree-root'));
        $this->get("/items/{$draft->id}")->assertNotFound(); // doesn't reveal the slug
        $this->get('/art/secret-work')->assertNotFound();
        $this->get('/art/Tree-Root')->assertNotFound();
    }

    public function test_the_server_html_carries_share_tags_and_product_data(): void
    {
        $artist = ArtistProfile::factory()->approved()->create(['display_name' => 'Nila Rahman']);
        $artwork = $this->artwork('Tree root', ['slug' => 'tree-root', 'title_bn' => null,
            'description' => 'Roots </script><script>alert(1)</script> & leaves.'], $artist);

        $html = $this->get('/art/tree-root')->assertOk()->getContent();
        $this->assertStringContainsString('<link rel="canonical" href="' . url('/art/tree-root') . '">', $html);
        $this->assertStringContainsString('<meta property="og:type" content="product">', $html);
        $this->assertStringContainsString('"@type":"Product"', $html);
        $this->assertStringContainsString('"priceCurrency":"BDT"', $html);
        $this->assertStringContainsString('"price":"4200.00"', $html);
        // Text from the artist can't break out of the tags or the JSON.
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('og:image" content="' . asset('images/share.jpg'), $html); // no picture yet
        $this->assertStringNotContainsString('noindex', $html);

        $this->get('/login')->assertSee('<meta name="robots" content="noindex, nofollow">', false);
        $this->get('/')->assertSee('"@type":"WebSite"', false)->assertSee('search_term_string', false);
    }

    public function test_sitemap_lists_only_public_pages(): void
    {
        Cache::flush();
        $artist = ArtistProfile::factory()->approved()->create(['slug' => 'nila-rahman']);
        $this->artwork('Live', ['slug' => 'live-work'], $artist);
        $this->artwork('Draft', ['slug' => 'draft-work', 'status' => ArtworkStatus::Draft, 'published_at' => null], $artist);
        ArtistProfile::factory()->create(['slug' => 'not-approved-yet']);
        Category::create(['name' => 'Paintings', 'slug' => 'paintings']);
        Category::create(['name' => 'Closed', 'slug' => 'closed', 'is_active' => false]);

        $xml = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent();
        $this->assertNotFalse(simplexml_load_string($xml));
        $this->assertStringContainsString(url('/art/live-work'), $xml);
        $this->assertStringContainsString(url('/artists/nila-rahman'), $xml);
        $this->assertStringContainsString(url('/shop'), $xml);
        $this->assertStringNotContainsString('draft-work', $xml);
        $this->assertStringNotContainsString('not-approved-yet', $xml);
        $this->assertSame(1, substr_count($xml, '/shop?category='));
    }

    public function test_robots_txt_hides_private_pages_but_not_artist_pages(): void
    {
        $robots = $this->get('/robots.txt')->assertOk()->getContent();
        $this->assertStringContainsString("Disallow: /admin/\n", $robots);
        $this->assertStringContainsString("Disallow: /artist$\n", $robots);
        $this->assertStringContainsString("Disallow: /artist/\n", $robots);
        $this->assertStringNotContainsString("Disallow: /artists", $robots);
        $this->assertStringNotContainsString("Disallow: /artist\n", $robots); // would also hide /artists/...
        $this->assertStringContainsString('Sitemap: ' . url('/sitemap.xml'), $robots);
    }
}
