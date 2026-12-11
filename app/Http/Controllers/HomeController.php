<?php

namespace App\Http\Controllers;

use App\Http\Resources\ArtworkResource;
use App\Models\Artwork;
use App\Support\Seo;

class HomeController extends Controller
{
    public function __invoke()
    {
        $artworks = Artwork::published()
            ->with(['mainVariant', 'media', 'artist.media', 'artist.user.media'])
            ->latest('published_at')
            ->limit(9)
            ->get();

        return inertia('Home', [
            // Banners the team put at the top of the page (step 6.1).
            'banners' => \App\Models\Banner::showing()->limit(\App\Models\Banner::MAX)->get()->map(fn (\App\Models\Banner $b) => [
                'id' => $b->id, 'title' => $b->translated('title'), 'subtitle' => $b->translated('subtitle'),
                'button' => $b->translated('button_text'), 'url' => $b->link_url, 'image_url' => $b->imageUrl(),
            ]),
            // The newest artwork with a large image leads the page; the rest fill the grid.
            'hero' => ($hero = $artworks->first(fn ($a) => $a->imageUrl('large')))
                ? (new ArtworkResource($hero))->withImageSize('large')->resolve()
                : null,
            'artworks' => ArtworkResource::collection($artworks->reject(fn ($a) => $a->is($hero))->take(8)->values())->resolve(),
        ])->withViewData('seo', Seo::make([
            'url' => route('index'),
            // Lets Google show a search box for the shop under the site's result.
            'json_ld' => [
                '@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => Seo::siteName(), 'url' => route('index'),
                'potentialAction' => ['@type' => 'SearchAction', 'target' => route('shop') . '?q={search_term_string}', 'query-input' => 'required name=search_term_string'],
            ],
        ]));
    }
}
