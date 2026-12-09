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
        $this->assertSame(1, substr_count($xml, '/category/'));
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
