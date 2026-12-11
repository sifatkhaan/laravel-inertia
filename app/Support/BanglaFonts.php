<?php

namespace App\Support;

use Mpdf\Language\LanguageToFont;

/** In PDFs, Bangla text uses the site's own font (Hind Siliguri); everything else keeps mPDF's choice. */
class BanglaFonts extends LanguageToFont
{
    public function getLanguageOptions($llcc, $adobeCJK)
    {
        $lang = strtolower(explode('-', (string) $llcc)[0]);
        if (in_array($lang, ['bn', 'ben'], true)) {
            return [false, 'hindsiliguri']; // [core font suitable, font]
        }

        return parent::getLanguageOptions($llcc, $adobeCJK);
    }
}
