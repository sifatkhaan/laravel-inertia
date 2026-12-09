<?php

namespace App\Http\Controllers;

use App\Enums\ArtistStatus;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\Blog;
use App\Models\Category;
use App\Support\Seo;
use Illuminate\Support\Facades\Cache;

/**
 * sitemap.xml and robots.txt for search engines (step 2.8). The sitemap lists only public pages: published
 * artworks with their (watermarked) picture, approved artists, active collections and journal posts.
 * Built at most once an hour; the whole list is one query per kind of page.
 */
class SitemapController extends Controller
{
    private const MAX_URLS = 45000; // the format allows 50,000 per file

    public function sitemap()
    {
        $xml = Cache::remember('sitemap.xml', now()->addHour(), function () {
            $urls = [
                ['loc' => route('index'), 'priority' => '1.0', 'changefreq' => 'daily'],
                ['loc' => route('shop'), 'priority' => '0.9', 'changefreq' => 'daily'],
            ];
            foreach (Category::where('is_active', true)->orderBy('id')->get(['id', 'parent_id', 'updated_at']) as $category) {
                $urls[] = ['loc' => $category->parent_id
                    ? route('categories.index', $category->parent_id) . '?subcategory_id=' . $category->id
                    : route('categories.index', $category->id), 'lastmod' => $category->updated_at, 'priority' => '0.7'];
            }
            foreach (Artwork::published()->with('media')->latest('published_at')->limit(self::MAX_URLS)->get() as $artwork) {
                $image = $artwork->imageUrl('large');
                $urls[] = ['loc' => $artwork->publicUrl(), 'lastmod' => $artwork->updated_at, 'priority' => '0.8',
                    'image' => $image ? url($image) : null, 'title' => $artwork->translated('title')];
            }
            foreach (ArtistProfile::where('status', ArtistStatus::Approved)->whereNotNull('slug')->get(['slug', 'updated_at']) as $artist) {
                $urls[] = ['loc' => route('artists.show', $artist->slug), 'lastmod' => $artist->updated_at, 'priority' => '0.6'];
            }
            foreach (Blog::latest('id')->limit(1000)->get(['id', 'updated_at']) as $blog) {
                $urls[] = ['loc' => route('blogs.show', $blog), 'lastmod' => $blog->updated_at, 'priority' => '0.4'];
            }

            return view('sitemap', ['urls' => array_slice($urls, 0, self::MAX_URLS)])->render();
        });

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots()
    {
        $lines = ['User-agent: *'];
        foreach (Seo::PRIVATE_PATHS as $path) {
            // "artist/*" covers everything under /artist/; a plain "artist" is that page only ($), so /artists/... stays open.
            $lines[] = 'Disallow: /' . (str_ends_with($path, '/*') ? substr($path, 0, -1) : $path . '$');
        }
        // Shop pages with filters or a search are endless copies of the same artworks.
        $lines[] = 'Disallow: /shop?*q=';
        $lines[] = '';
        $lines[] = 'Sitemap: ' . route('sitemap');

        return response(implode("\n", $lines) . "\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
