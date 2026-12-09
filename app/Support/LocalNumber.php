<?php

namespace App\Support;

use Illuminate\Support\Number;

/** Numbers, money and dates written for the current language (Bangla digits in Bangla), for emails and print pages. */
class LocalNumber
{
    private const BANGLA = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];

    public static function digits(int|float|string|null $value): string
    {
        $text = (string) $value;

        return app()->getLocale() === 'bn' ? strtr($text, self::BANGLA) : $text;
    }

    /** ৳ ১,২০,০০০ in Bangla, ৳ 1,20,000 in English (South Asian grouping, as people write it here). */
    public static function taka(int|float|string|null $amount): string
    {
        $value = (float) $amount;
        $precision = $value == floor($value) ? 0 : 2;

        return '৳ ' . self::digits(Number::format($value, precision: $precision, locale: 'en_IN'));
    }

    public static function date(?\DateTimeInterface $date, string $format = 'j F Y'): string
    {
        return $date ? self::digits(\Illuminate\Support\Carbon::instance($date)->setTimezone(config('app.local_timezone'))->locale(app()->getLocale())->translatedFormat($format)) : '';
    }
}
