<?php

namespace App\Services;

use App\Models\AgreementAcceptance;
use App\Models\ArtistProfile;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/** The Artist Agreement as shown to the artist now, and recording that they accepted it. */
class ArtistAgreement
{
    public const DOCUMENT = 'artist-agreement';

    /** The text in the current language with today's commission and fee filled in. */
    public function text(): string
    {
        $page = Page::where('slug', self::DOCUMENT)->firstOrFail();
        $bn = app()->getLocale() === 'bn';

        return strtr((string) $page->translated('body'), [
            '{commission}' => $this->number((float) Setting::get('commission.minimum_rate', 15), $bn),
            '{fee}' => $this->number((float) Setting::get('registration.fee', 1000), $bn),
        ]);
    }

    public function title(): string
    {
        return (string) Page::where('slug', self::DOCUMENT)->firstOrFail()->translated('title');
    }

    /** Safe HTML for showing the text (raw HTML in the source is removed). */
    public function html(): string
    {
        return Str::markdown($this->text(), ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }

    public function version(): string
    {
        return substr(hash('sha256', $this->text()), 0, 16);
    }

    public function accept(User $user, ArtistProfile $profile, string $signedName, Request $request): AgreementAcceptance
    {
        $acceptance = AgreementAcceptance::create([
            'user_id' => $user->id,
            'artist_profile_id' => $profile->id,
            'document' => self::DOCUMENT,
            'version' => $this->version(),
            'locale' => app()->getLocale(),
            'body' => $this->text(),
            'signed_name' => $signedName,
            'ip' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
            'accepted_at' => now(),
        ]);

        $profile->forceFill(['agreement_accepted_at' => $acceptance->accepted_at])->save();

        return $acceptance;
    }

    private function number(float $value, bool $bn): string
    {
        $text = Number::format($value, maxPrecision: 2, locale: 'en_IN');

        return $bn ? strtr($text, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']) : $text;
    }
}
