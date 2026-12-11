<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Services\SitePages;
use App\Support\Seo;

/** A published page of the site (step 6.1): /p/terms, /p/privacy and so on. Drafts are "not found". */
class PageController extends Controller
{
    public function show(string $slug)
    {
        $page = Page::where('slug', $slug)->where('is_published', true)->firstOrFail();
        $title = $page->translated('title');
        $body = app()->getLocale() === 'bn' && filled($page->body_bn) ? $page->body_bn : $page->body;

        return inertia('Page', [
            'page' => [
                'slug' => $page->slug,
                'title' => $title,
                'html' => SitePages::html($body),
                'updated_at' => $page->updated_at?->toIso8601String(),
            ],
        ])->withViewData('seo', Seo::make([
            'title' => $title,
            'description' => Seo::text(SitePages::fill((string) $body)),
            'url' => route('pages.show', $page->slug),
        ]));
    }
}
