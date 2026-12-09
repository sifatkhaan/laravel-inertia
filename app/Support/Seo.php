<?php

namespace App\Support;

use App\Models\Artwork;
use Illuminate\Support\Str;

/**
 * Tags in the page's <head> for search engines and link previews (Facebook, WhatsApp, Messenger) (step 2.8).
 * They are written into the HTML by the server because those preview robots don't run JavaScript; each tag
 * stays for the address it was written for; only the <title> carries the `inertia` attribute, so the browser can update it.
 * Every text is escaped by Blade; JSON-LD is encoded with JSON_HEX_TAG so a title can't close the <script>.
 */
class Seo
{
    /** Pages search engines should leave out: panels, account and sign-in pages, checkout. */
    public const PRIVATE_PATHS = [
        'admin', 'admin/*', 'artist', 'artist/*', 'profile', 'profile/*', 'login', 'register', 'forgot-password',
        'reset-password/*', 'verify-email', 'verify-email/*', 'confirm-password', 'sell-item/*', 'blogs/create', 'cart', 'wishlist', 'addresses', 'checkout', 'checkout/*', 'orders', 'orders/*', 'messages', 'messages/*', 'offers', 'viewings',
    ];

    public static function siteName(): string
    {
        return app()->getLocale() === 'bn' ? 'বর্ণবিলাস' : 'Borno Bilash';
    }

    /**
     * @param  array{title?: ?string, description?: ?string, image?: ?string, url?: ?string, type?: string, json_ld?: array, noindex?: bool}  $meta
     */
    public static function make(array $meta = []): array
    {
        $site = self::siteName();
        $title = filled($meta['title'] ?? null) ? $meta['title'] . ' - ' . $site : $site;

        return [
            'site' => $site,
            'title' => $title,
            'description' => self::text($meta['description'] ?? null) ?: self::defaultDescription(),
            'image' => self::absolute($meta['image'] ?? null) ?? asset('images/share.jpg'),
            'url' => self::absolute($meta['url'] ?? null) ?? url()->current(),
            'type' => $meta['type'] ?? 'website',
            'locale' => app()->getLocale() === 'bn' ? 'bn_BD' : 'en_US',
            'json_ld' => $meta['json_ld'] ?? null,
            'noindex' => (bool) ($meta['noindex'] ?? false) || request()->is(...self::PRIVATE_PATHS),
        ];
    }

    public static function defaultDescription(): string
    {
        return __('Original art by artists from Bangladesh: paintings, drawings, sculpture and crafts, delivered safely to your door.');
    }

    /** Meta and structured data (schema.org Product) for an artwork's page. */
    public static function artwork(Artwork $artwork): array
    {
        $variant = $artwork->mainVariant;
        $title = $artwork->translated('title');
        $artist = $artwork->artist?->display_name;
        $url = $artwork->publicUrl();
        $image = $artwork->imageUrl('large') ?? $artwork->imageUrl('medium');
        $description = self::text($artwork->translated('description'))
            ?: __(':title by :artist', ['title' => $title, 'artist' => $artist]);

        $product = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $title,
            'description' => $description,
            'image' => $image ? [self::absolute($image)] : null,
            'url' => $url,
            'sku' => $variant?->sku,
            'category' => $artwork->category?->translated('name'),
            'brand' => $artist ? ['@type' => 'Brand', 'name' => $artist] : null,
            'offers' => $variant ? [
                '@type' => 'Offer',
                'price' => number_format((float) $variant->price, 2, '.', ''),
                'priceCurrency' => 'BDT',
                'availability' => $variant->stock > 0 ? 'https://schema.org/InStock' : 'https://schema.org/SoldOut',
                'itemCondition' => 'https://schema.org/NewCondition',
                'url' => $url,
            ] : null,
            'aggregateRating' => $artwork->rating_count > 0 ? [
                '@type' => 'AggregateRating', 'ratingValue' => (float) $artwork->rating_avg, 'reviewCount' => (int) $artwork->rating_count,
            ] : null,
        ]);

        return self::make([
            'title' => $artist ? __(':title by :artist', ['title' => $title, 'artist' => $artist]) : $title,
            'description' => $description,
            'image' => $artwork->shareImageUrl() ?? $image,
            'url' => $url,
            'type' => 'product',
            'json_ld' => $product,
        ]);
    }

    /** One line of plain text, at most 160 characters (what search results show). */
    public static function text(?string $text, int $limit = 160): string
    {
        $plain = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $text)));

        return Str::limit($plain, $limit, '…');
    }

    private static function absolute(?string $url): ?string
    {
        if (blank($url)) {
            return null;
        }

        return Str::startsWith($url, ['http://', 'https://']) ? $url : url($url);
    }
}
