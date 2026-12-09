<?php

namespace App\Support;

/**
 * Hides ways to deal outside the platform in what people write to each other (step 3.9, plan 14.2):
 * phone numbers (also in Bangla digits or broken up with spaces), emails, links, social and chat apps,
 * and "send it by bKash / Nagad". It can't catch everything; the aim is to make going around us hard,
 * and every hit is flagged for the team.
 */
class ContactMask
{
    private const D = '[0-9০-৯]';

    /** @return array{text: string, flagged: bool} */
    public static function apply(string $text): array
    {
        $hits = 0;
        $d = self::D;
        $sep = '[\s\-\.\x{2010}-\x{2015}\(\)]*';

        $rules = [
            // Emails, and "name at gmail dot com".
            '/[\p{L}\p{N}._%+\-]+\s*(?:@|\(at\)|\[at\])\s*[\p{L}\p{N}\-]+(?:\s*(?:\.|\(dot\)|\[dot\])\s*[\p{L}]{2,})+/iu' => '•••@•••',
            '/\b[\p{L}\p{N}._]+\s+at\s+(?:gmail|yahoo|hotmail|outlook|icloud|proton\w*)(?:\s+dot\s+com)?\b/iu' => '•••@•••',
            // Links and bare domains.
            '/\b(?:https?:\/\/|www\.)\S+/iu' => '[•••]',
            '/\b[\p{L}\p{N}\-]+\s*\.\s*(?:com|net|org|info|me|io|ly|link|shop|store|xyz|bd|com\s*\.\s*bd)\b(?:\/\S*)?/iu' => '[•••]',
            // Bangladeshi mobile numbers: 01XXXXXXXXX, +880 1X..., in any digits, with spaces or dashes.
            "/(?:(?:\+|০০|00)?\s*(?:88|৮৮)$sep)?(?:0|০)$sep(?:1|১)$sep(?:[3-9৩-৯])(?:$sep$d){8}/u" => null,
            // Any other long run of digits (9 or more, spaces or dashes between), e.g. a number written in parts.
            "/$d(?:$sep$d){8,}/u" => null,
            // Chat and social apps, and handles.
            '/\b(?:whats\s*app|wa\.me|imo|viber|telegram|t\.me|signal|messenger|facebook|fb|insta(?:gram)?|tik\s*tok|snap\s*chat|skype|zoom)\b/iu' => '•••',
            '/(?:হোয়াটস\s*অ্যাপ|হোয়াটসঅ্যাপ|ইমো|ভাইবার|টেলিগ্রাম|মেসেঞ্জার|ফেসবুক|ইনস্টাগ্রাম)/u' => '•••',
            '/(?<![\p{L}\p{N}])@[A-Za-z0-9_.]{3,}/u' => '@•••',
            // Paying outside: "bKash me", "send to Nagad"...
            '/\b(?:b\s*kash|bikash|nagad|rocket|upay|tap\s*pay|sure\s*cash)\b/iu' => '•••',
            '/(?:বিকাশ|নগদ|রকেট|উপায়)/u' => '•••',
        ];

        foreach ($rules as $pattern => $replacement) {
            $text = preg_replace_callback($pattern, function ($m) use (&$hits, $replacement) {
                $hits++;

                return $replacement ?? self::number($m[0]);
            }, $text) ?? $text;
        }

        return ['text' => $text, 'flagged' => $hits > 0];
    }

    /** Keeps the first three digits so it still reads like a number: 017********. */
    private static function number(string $match): string
    {
        preg_match_all('/' . self::D . '/u', $match, $digits);
        $all = $digits[0];
        $start = implode('', array_slice($all, 0, 3));

        return $start . str_repeat('*', max(0, count($all) - 3));
    }
}
