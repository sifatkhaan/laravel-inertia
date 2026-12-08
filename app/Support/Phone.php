<?php

namespace App\Support;

/** Bangladeshi mobile numbers, stored as 01XXXXXXXXX. */
class Phone
{
    public const PATTERN = '/^01[3-9]\d{8}$/';

    /** "+880 1712-345678", "8801712345678", "01712 345678" => "01712345678". */
    public static function normalize(?string $phone): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }
        $digits = preg_replace('/\D+/', '', $phone);
        if (str_starts_with($digits, '880')) {
            $digits = substr($digits, 2);
        }

        return $digits;
    }

    public static function isValid(?string $phone): bool
    {
        return $phone !== null && preg_match(self::PATTERN, $phone) === 1;
    }
}
