<?php

namespace App\Support;

use App\Models\Setting;

/** The two site languages. Bangla is the default; English is for overseas buyers. */
final class Locale
{
    public const SUPPORTED = ['bn', 'en'];

    public static function isSupported(?string $locale): bool
    {
        return in_array($locale, self::SUPPORTED, true);
    }

    /** The site default from settings (admin can change it), else Bangla. */
    public static function default(): string
    {
        $locale = Setting::get('locale.default', 'bn');

        return self::isSupported($locale) ? $locale : 'bn';
    }
}
