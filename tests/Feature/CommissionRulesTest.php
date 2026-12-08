<?php

namespace Tests\Feature;

use App\Enums\ArtistStatus;
use App\Enums\Role;
use App\Models\AgreementAcceptance;
use App\Models\ArtistProfile;
use App\Models\Setting;
use App\Models\User;
use App\Services\ArtistAgreement;
use App\Services\Commission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** Lower commission on expensive work, a cap per artwork, and the no-deals-outside clause (step 1.7). */
class CommissionRulesTest extends TestCase
{
    use RefreshDatabase;

    private function commission(): Commission
    {
        return app(Commission::class);
    }

    public function test_the_part_above_a_band_pays_the_lower_rate()
    {
        // Default rules: 10% on the part above ৳1,00,000.
        $this->assertSame('750.00', $this->commission()->calculate(15, 5000)['commission']);
        $this->assertSame('15000.00', $this->commission()->calculate(15, 100000)['commission']);

        $sale = $this->commission()->calculate(15, 250000);
        $this->assertSame('30000.00', $sale['commission']); // 15,000 + 10% of 1,50,000
        $this->assertSame('220000.00', $sale['earning']);
        $this->assertSame(12.0, $sale['rate']);
        $this->assertCount(2, $sale['parts']);
    }

    public function test_several_bands_a_cap_and_rounding()
    {
        Setting::set('commission.tiers', [['above' => 500000, 'rate' => 5], ['above' => 100000, 'rate' => 10]]); // any order
        $this->assertSame('60000.00', $this->commission()->calculate(15, 600000)['commission']); // 15,000 + 40,000 + 5,000

        Setting::set('commission.max_per_item', 50000);
        $capped = $this->commission()->calculate(15, 600000);
        $this->assertSame('50000.00', $capped['commission']);
        $this->assertTrue($capped['capped']);

        $this->assertSame('50.00', $this->commission()->calculate(15, '333.33')['commission']); // 49.9995 rounds up
        $this->assertSame('0.00', $this->commission()->calculate(15, 0)['commission']);
    }

    public function test_a_band_never_raises_an_artists_rate()
    {
        // An artist on 8% (set below today's minimum before it changed) keeps 8% on expensive work too.
        $this->assertSame('16000.00', $this->commission()->calculate(8, 200000)['commission']);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::Admin->value);

        return $admin;
    }

    private function rules(array $change = []): array
    {
        return array_merge([
            'minimum_rate' => 15, 'default_rate' => 15,
            'tiers' => [['above' => 100000, 'rate' => 10], ['above' => 500000, 'rate' => 7]],
            'max_per_item' => 60000, 'lock_months' => 18,
        ], $change);
    }

    public function test_only_admins_who_manage_settings_change_the_rules_after_confirming_the_password()
    {
        $this->put('/admin/settings/commission', $this->rules())->assertRedirect('/login');

        $moderator = User::factory()->create();
        $moderator->assignRole(Role::Moderator->value);
        $this->actingAs($moderator)->withSession(['auth.password_confirmed_at' => time()])
            ->put('/admin/settings/commission', $this->rules())->assertForbidden();

        $this->flushSession();
        $this->actingAs($this->admin())->get('/admin/settings/commission')->assertRedirect(route('password.confirm'));
        $this->assertSame(12, Commission::lockMonths());
    }

    public function test_saving_the_rules_is_validated_and_logged()
    {
        $this->actingAs($this->admin())->withSession(['auth.password_confirmed_at' => time()]);
        $this->get('/admin/settings/commission')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Settings/Commission')->where('settings.lock_months', 12));

        $this->put('/admin/settings/commission', $this->rules(['default_rate' => 12]))->assertSessionHasErrors('default_rate');
        $this->put('/admin/settings/commission', $this->rules(['tiers' => [['above' => 100000, 'rate' => 15]]]))->assertSessionHasErrors('tiers.0.rate');
        $this->put('/admin/settings/commission', $this->rules(['tiers' => [['above' => 100000, 'rate' => 5], ['above' => 500000, 'rate' => 9]]]))
            ->assertSessionHasErrors('tiers');
        $this->put('/admin/settings/commission', $this->rules(['tiers' => [['above' => 100000, 'rate' => 9], ['above' => 100000, 'rate' => 8]]]))
            ->assertSessionHasErrors('tiers.0.above');
        $this->put('/admin/settings/commission', $this->rules(['max_per_item' => 10]))->assertSessionHasErrors('max_per_item');
        $this->assertSame(12, Commission::lockMonths()); // nothing saved yet

        $this->put('/admin/settings/commission', $this->rules())->assertSessionHasNoErrors();
        $this->assertSame([['above' => 100000, 'rate' => 10.0], ['above' => 500000, 'rate' => 7.0]], Commission::tiers());
        $this->assertSame(60000, Commission::maxPerItem());
        $this->assertSame(18, Commission::lockMonths());
        $this->assertTrue(Activity::where('event', 'updated')->where('subject_type', (new Setting)->getMorphClass())->exists());

        $this->put('/admin/settings/commission', $this->rules(['tiers' => [], 'max_per_item' => null]))->assertSessionHasNoErrors();
        $this->assertSame([], Commission::tiers());
        $this->assertNull(Commission::maxPerItem());
    }

    public function test_the_agreement_states_the_rules_in_both_languages_with_one_version()
    {
        $agreement = app(ArtistAgreement::class);
        $this->assertStringContainsString('12 months', $agreement->text('en'));
        $this->assertStringContainsString('১২ মাস', $agreement->text('bn'));
        $this->assertStringContainsString('10% on the part of the price above ৳1,00,000', $agreement->text('en'));
        $this->assertStringContainsString('৳১,০০,০০০-এর উপরের অংশে ১০%', $agreement->text('bn'));
        $this->assertStringNotContainsString('{', $agreement->text('en') . $agreement->text('bn'));

        app()->setLocale('en');
        $english = $agreement->version();
        app()->setLocale('bn');
        $this->assertSame($english, $agreement->version());

        Setting::set('bypass.lock_months', 6);
        $this->assertNotSame($english, $agreement->version());

        // No bands and no cap: the line goes away.
        Setting::set('commission.tiers', []);
        $this->assertStringNotContainsString('Expensive work', $agreement->text('en'));
    }

    public function test_approved_artists_accept_the_changed_agreement_again()
    {
        $profile = ArtistProfile::factory()->approved()->create();
        $user = $profile->user;
        app(ArtistAgreement::class)->accept($user, $profile, $profile->display_name, request());

        $this->actingAs($user)->get('/artist')->assertInertia(fn (Assert $page) => $page->where('agreementCurrent', true)
            ->where('lockMonths', 12)->where('commission.tiers.0.rate', 10)->has('commission.examples', 4));

        Setting::set('commission.max_per_item', 40000);
        $this->get('/artist')->assertInertia(fn (Assert $page) => $page->where('agreementCurrent', false));
        $this->get('/artist/agreement')->assertOk()->assertInertia(fn (Assert $page) => $page->component('ArtistPanel/Agreement')->where('accepted', false));

        $this->post('/artist/agreement', ['signed_name' => 'X Y Z'])->assertSessionHasErrors('accepted');
        $this->post('/artist/agreement', ['accepted' => '1', 'signed_name' => $profile->display_name])->assertRedirect(route('artist.dashboard'));
        $this->assertSame(2, AgreementAcceptance::where('artist_profile_id', $profile->id)->count());
        $this->get('/artist')->assertInertia(fn (Assert $page) => $page->where('agreementCurrent', true));

        // Signing again when already current changes nothing.
        $this->post('/artist/agreement', ['accepted' => '1', 'signed_name' => $profile->display_name])->assertRedirect(route('artist.dashboard'));
        $this->assertSame(2, AgreementAcceptance::where('artist_profile_id', $profile->id)->count());

        // Not an approved artist: no entry.
        $profile->forceFill(['status' => ArtistStatus::Suspended])->save();
        $this->post('/artist/agreement', ['accepted' => '1', 'signed_name' => $profile->display_name])->assertRedirect(route('artist.apply.status'));
    }

    public function test_the_join_page_shows_the_rules()
    {
        $this->get('/artists/join')->assertInertia(fn (Assert $page) => $page->where('tiers.0.above', 100000)->where('maxPerItem', null));
    }
}
