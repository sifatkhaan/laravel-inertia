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

    /** The text in a language (default: the current one) with today's commission, fee and limits filled in. */
    public function text(?string $locale = null): string
    {
        $page = Page::where('slug', self::DOCUMENT)->firstOrFail();
        $bn = ($locale ?? app()->getLocale()) === 'bn';
        $body = $bn && filled($page->body_bn) ? $page->body_bn : ($page->body ?? $page->body_bn);
        $terms = $this->highValueTerms($bn);

        return strtr((string) $body, [
            '{commission}' => $this->number((float) Setting::get('commission.minimum_rate', 15), $bn),
            '{fee}' => $this->number((float) app(RegistrationFee::class)->amount(), $bn),
            '{lock_months}' => $this->number(Commission::lockMonths(), $bn),
            // A line of its own; gone when there are no bands and no cap.
            "{high_value_terms}\n" => $terms === '' ? '' : "- {$terms}\n",
        ]);
    }

    /** Lower rates on expensive work and the cap per artwork, in words. */
    public function highValueTerms(bool $bn): string
    {
        $taka = fn ($amount) => '৳' . $this->number((float) $amount, $bn);
        $bands = collect(Commission::tiers())->map(fn ($tier) => $bn
            ? "দামের {$taka($tier['above'])}-এর উপরের অংশে {$this->number($tier['rate'], $bn)}%"
            : "{$this->number($tier['rate'], $bn)}% on the part of the price above {$taka($tier['above'])}");
        $cap = Commission::maxPerItem();

        $sentences = [];
        if ($bands->isNotEmpty()) {
            $sentences[] = $bn
                ? 'দামি কাজে commission কম: ' . $bands->join('; ') . ' (আপনার হারের চেয়ে বেশি কখনো নয়)।'
                : 'Expensive work pays a lower commission: ' . $bands->join('; ') . ' (never more than your own rate).';
        }
        if ($cap !== null) {
            $sentences[] = $bn
                ? "একটা শিল্পকর্মে commission কখনো {$taka($cap)}-এর বেশি নয়।"
                : "The commission on one artwork is never more than {$taka($cap)}.";
        }

        return implode(' ', $sentences);
    }

    /** True when the artist's latest signature is for the text as it is now. */
    public function isAcceptedBy(ArtistProfile $profile): bool
    {
        return AgreementAcceptance::where('artist_profile_id', $profile->id)->where('document', self::DOCUMENT)
            ->latest('id')->value('version') === $this->version();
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

    /** Same for both languages: changes only when the terms change, not with the reader's language. */
    public function version(): string
    {
        return substr(hash('sha256', $this->text('en') . "\n---\n" . $this->text('bn')), 0, 16);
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
