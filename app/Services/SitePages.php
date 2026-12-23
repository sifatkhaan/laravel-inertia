<?php

namespace App\Services;

use App\Models\Page;
use App\Models\Setting;
use App\Support\LocalNumber;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The team's pages (step 6.1). Text is Markdown, turned into HTML on the server with raw HTML stripped and unsafe
 * links (javascript:, data:) removed, so a page can never carry a script. Words in {braces} are filled in from
 * the settings, so a policy never shows an old number.
 */
class SitePages
{
    private const FOOTER_CACHE = 'site-pages.footer';

    /** Addresses that belong to the site: a page can't take them. */
    public const RESERVED = ['admin', 'artist', 'artists', 'api', 'login', 'register', 'shop', 'cart', 'checkout', 'orders', 'p', 'blog', 'blogs'];

    public static function html(?string $markdown): string
    {
        // Markdown only knows 1. 2. 3.; a list numbered ১. ২. ৩. becomes a list too (shown in Bangla digits by the CSS).
        $markdown = preg_replace_callback('/^[০-৯]{1,3}(?=\. )/mu', fn ($m) => strtr($m[0], ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']), str_replace("\r\n", "\n", (string) $markdown));

        return Str::markdown(self::fill($markdown), ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }

    /** {site}, {return_days}, {escrow_days}, {cod_max}. */
    public static function fill(string $text): string
    {
        $cod = Setting::get('order.cod_max_amount');

        return strtr($text, [
            '{site}' => __('Borno Bilash'),
            '{return_days}' => LocalNumber::digits(ReturnDesk::windowDays()),
            '{escrow_days}' => LocalNumber::digits(Ledger::holdDays()),
            '{cod_max}' => $cod ? LocalNumber::taka((float) $cod) : __('any amount'),
        ]);
    }

    /** Published pages for the footer, in their group and order. */
    public static function footer(): array
    {
        $pages = Cache::rememberForever(self::FOOTER_CACHE, fn () => Page::where('is_published', true)->whereNotNull('footer_group')
            ->orderBy('sort_order')->get(['slug', 'title', 'title_bn', 'footer_group'])->toArray());

        return collect($pages)->map(fn ($p) => [
            'slug' => $p['slug'],
            'title' => app()->getLocale() === 'bn' && filled($p['title_bn']) ? $p['title_bn'] : $p['title'],
            'group' => $p['footer_group'],
        ])->all();
    }

    public static function forgetFooter(): void
    {
        Cache::forget(self::FOOTER_CACHE);
    }
}
