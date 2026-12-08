<?php

namespace Tests\Feature;

use App\Enums\ArtistStatus;
use App\Enums\Role;
use App\Models\ArtistProfile;
use App\Models\ArtistRegistration;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\RegistrationPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Registration fee and coupons (step 1.4). No payment yet: the fee is noted as due or waived. */
class ArtistFeeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function photo(int $width = 800, int $height = 600): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, $width, $height, imagecolorallocate($image, 160, 110, 80));
        ob_start();
        imagejpeg($image, null, 85);

        return UploadedFile::fake()->createWithContent('work.jpg', ob_get_clean());
    }

    /** Someone who has done every step up to the fee. */
    private function applicant(string $name = 'Nila Rahman'): User
    {
        $user = User::factory()->customer()->create(['name' => $name]);
        $this->actingAs($user)->post('/artist/apply/profile', [
            'display_name' => $name, 'bio' => str_repeat('I paint rivers and boats in ink. ', 3),
            'division' => 'Dhaka', 'district' => 'Gazipur',
        ]);
        foreach (['photo', 'portfolio', 'portfolio', 'portfolio'] as $collection) {
            $this->post('/artist/apply/media', ['collection' => $collection, 'file' => $this->photo()]);
        }
        $this->withSession(['auth.password_confirmed_at' => time()]);
        $this->post('/artist/apply/payout', ['type' => 'bkash', 'account_name' => $name, 'account_number' => '01712345678']);
        $this->post('/artist/apply/identity', [
            'nid_number' => (string) random_int(1000000000, 9999999999), 'name_on_nid' => $name, 'date_of_birth' => '1995-04-12',
            'front' => $this->photo(1000, 640), 'back' => $this->photo(1000, 640),
        ]);

        return $user;
    }

    private function coupon(array $attributes = []): Coupon
    {
        return Coupon::create($attributes + [
            'code' => 'ARTIST50', 'scope' => Coupon::SCOPE_REGISTRATION, 'type' => Coupon::TYPE_PERCENT, 'value' => 50, 'is_active' => true,
        ]);
    }

    private function registrationOf(User $user): ?ArtistRegistration
    {
        return ArtistProfile::where('user_id', $user->id)->first()?->registration()->first();
    }

    private function send(): \Illuminate\Testing\TestResponse
    {
        return $this->post('/artist/apply/agreement', ['accepted' => '1', 'signed_name' => 'Nila Rahman']);
    }

    public function test_fee_step_comes_after_identity_and_shows_the_plan_fee()
    {
        $user = User::factory()->customer()->create();
        $this->actingAs($user)->post('/artist/apply/profile', [
            'display_name' => 'Nila', 'bio' => str_repeat('I paint rivers and boats in ink. ', 3), 'division' => 'Dhaka', 'district' => 'Gazipur',
        ]);
        $this->get('/artist/apply/fee')->assertRedirect(route('artist.apply.samples'));

        $this->applicant('Rafi Ahmed');
        $this->get('/artist/apply/fee')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Artist/Apply/Fee')->where('fee', 1000)->where('profile.registration', null));
        // The agreement waits until the fee step is done.
        $this->get('/artist/apply/agreement')->assertRedirect(route('artist.apply.fee'));
    }

    public function test_continuing_without_a_coupon_notes_the_full_fee_as_due()
    {
        $user = $this->applicant();
        $this->post('/artist/apply/fee')->assertRedirect(route('artist.apply.agreement'));

        $registration = $this->registrationOf($user);
        $this->assertSame('1000.00', $registration->fee);
        $this->assertSame('0.00', $registration->discount);
        $this->assertSame('1000.00', $registration->amount_due);
        $this->assertSame('due', $registration->status->value);
        $this->assertFalse($registration->isLocked());
        $this->assertSame(0, $registration->payments()->count()); // no payment taken
    }

    public function test_percent_fixed_and_free_coupons()
    {
        $user = $this->applicant();
        $this->coupon(['code' => 'HALF', 'type' => 'percent', 'value' => 50, 'max_discount' => 300]);
        $this->coupon(['code' => 'TWOHUNDRED', 'type' => 'fixed', 'value' => 200]);
        $this->coupon(['code' => 'BIG', 'type' => 'fixed', 'value' => 5000]);
        $this->coupon(['code' => 'WELCOME', 'type' => 'free', 'value' => 0]);

        // Comes right after ~10 uploads and saves: each route has its own rate limit, so this is not refused.
        $this->post('/artist/apply/fee/coupon', ['coupon' => ' half '])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('700.00', $this->registrationOf($user)->amount_due); // 50% capped at ৳300

        $this->post('/artist/apply/fee/coupon', ['coupon' => 'twohundred']);
        $this->assertSame('800.00', $this->registrationOf($user)->amount_due);

        $this->post('/artist/apply/fee/coupon', ['coupon' => 'BIG']);
        $this->assertSame('0.00', $this->registrationOf($user)->amount_due); // never below zero

        $this->post('/artist/apply/fee/coupon', ['coupon' => 'WELCOME']);
        $registration = $this->registrationOf($user);
        $this->assertSame('1000.00', $registration->discount);
        $this->assertSame('waived', $registration->status->value);

        $this->delete('/artist/apply/fee/coupon');
        $this->assertSame('1000.00', $this->registrationOf($user)->amount_due);
        $this->assertNull($this->registrationOf($user)->coupon_id);
        // Nothing is counted until the application is sent.
        $this->assertSame(0, CouponRedemption::count());
        $this->assertSame(0, Coupon::sum('used_count'));
    }

    public function test_bad_coupons_are_refused_without_saying_which_codes_exist()
    {
        $user = $this->applicant();
        $someoneElse = User::factory()->create();
        $this->coupon(['code' => 'OFF', 'is_active' => false]);
        $this->coupon(['code' => 'ORDER10', 'scope' => Coupon::SCOPE_ORDER]);
        $this->coupon(['code' => 'PRIVATE', 'user_id' => $someoneElse->id]);
        $this->coupon(['code' => 'OLD', 'ends_at' => now()->subDay()]);
        $this->coupon(['code' => 'LATER', 'starts_at' => now()->addDay()]);
        $this->coupon(['code' => 'GONE', 'usage_limit' => 1])->forceFill(['used_count' => 1])->save();

        $invalid = __('This coupon code is not valid.');
        foreach (['NOSUCH', 'OFF', 'ORDER10', 'PRIVATE', 'bad code!'] as $code) {
            $this->post('/artist/apply/fee/coupon', ['coupon' => $code])->assertSessionHasErrors(['coupon' => $invalid]);
        }
        // Guessing codes is slow: 6 tries a minute.
        $this->post('/artist/apply/fee/coupon', ['coupon' => 'GUESS1']);
        $this->post('/artist/apply/fee/coupon', ['coupon' => 'GUESS2'])->assertStatus(429);
        $this->travel(61)->seconds();

        $this->post('/artist/apply/fee/coupon', ['coupon' => 'OLD'])->assertSessionHasErrors(['coupon' => __('This coupon has expired.')]);
        $this->post('/artist/apply/fee/coupon', ['coupon' => 'LATER'])->assertSessionHasErrors(['coupon' => __('This coupon cannot be used yet.')]);
        $this->post('/artist/apply/fee/coupon', ['coupon' => 'GONE'])->assertSessionHasErrors(['coupon' => __('This coupon has been used up.')]);

        $this->assertNull($this->registrationOf($user));
    }

    public function test_a_coupon_for_one_artist_works_only_for_them()
    {
        $user = $this->applicant();
        $this->coupon(['code' => 'NILA', 'type' => 'free', 'user_id' => $user->id]);

        $this->post('/artist/apply/fee/coupon', ['coupon' => 'NILA'])->assertSessionHasNoErrors();
        $this->assertSame('0.00', $this->registrationOf($user)->amount_due);
    }

    public function test_sending_the_application_counts_the_coupon_once_and_locks_the_fee()
    {
        $user = $this->applicant();
        $coupon = $this->coupon(['code' => 'HALF', 'usage_limit' => 5]);
        $this->post('/artist/apply/fee/coupon', ['coupon' => 'HALF']);
        $this->post('/artist/apply/fee');

        $this->send()->assertRedirect(route('artist.apply.status'));

        $registration = $this->registrationOf($user);
        $this->assertTrue($registration->isLocked());
        $this->assertSame('500.00', $registration->amount_due);
        $this->assertSame(1, $coupon->fresh()->used_count);
        $this->assertDatabaseHas('coupon_redemptions', [
            'coupon_id' => $coupon->id, 'user_id' => $user->id, 'redeemable_id' => $registration->id, 'discount_amount' => '500.00',
        ]);

        // Sent back and sent again: not counted twice, and the coupon can't be swapped.
        ArtistProfile::where('user_id', $user->id)->first()->forceFill(['status' => ArtistStatus::Rejected])->save();
        $this->coupon(['code' => 'FREEBIE', 'type' => 'free']);
        $this->post('/artist/apply/fee/coupon', ['coupon' => 'FREEBIE'])->assertStatus(409);
        $this->delete('/artist/apply/fee/coupon')->assertStatus(409);
        $this->send()->assertRedirect(route('artist.apply.status'));
        $this->assertSame(1, $coupon->fresh()->used_count);
        $this->assertSame(1, CouponRedemption::count());
        $this->assertSame('500.00', $this->registrationOf($user)->amount_due);
    }

    public function test_a_coupon_used_up_before_sending_falls_back_to_the_full_fee()
    {
        $first = $this->applicant('Nila Rahman');
        $coupon = $this->coupon(['code' => 'ONEONLY', 'type' => 'free', 'usage_limit' => 1]);
        $this->post('/artist/apply/fee/coupon', ['coupon' => 'ONEONLY']);
        $this->post('/artist/apply/fee');

        $second = $this->applicant('Rafi Ahmed');
        $this->post('/artist/apply/fee/coupon', ['coupon' => 'ONEONLY'])->assertSessionHasNoErrors();
        $this->post('/artist/apply/fee');

        // Nila sends first and gets it.
        $this->actingAs($first);
        $this->send()->assertRedirect(route('artist.apply.status'));

        // Rafi sends afterwards: told, back to the full fee, application not sent.
        $this->actingAs($second);
        $this->post('/artist/apply/agreement', ['accepted' => '1', 'signed_name' => 'Rafi Ahmed'])
            ->assertRedirect(route('artist.apply.fee'))->assertSessionHasErrors('coupon');
        $this->assertSame(ArtistStatus::Draft, ArtistProfile::where('user_id', $second->id)->first()->status);
        $this->assertSame('1000.00', $this->registrationOf($second)->amount_due);
        $this->assertSame(1, $coupon->fresh()->used_count);
    }

    public function test_the_fee_comes_from_the_active_plan()
    {
        RegistrationPlan::query()->update(['fee' => 1500]);
        $user = $this->applicant();
        $this->post('/artist/apply/fee');
        $this->assertSame('1500.00', $this->registrationOf($user)->amount_due);

        $this->get('/artists/join')->assertInertia(fn (Assert $page) => $page->where('fee', 1500));
    }

    public function test_money_fields_cannot_be_mass_assigned()
    {
        $this->expectException(\Illuminate\Database\Eloquent\MassAssignmentException::class);
        ArtistRegistration::create(['amount_due' => 0, 'status' => 'waived']);
    }

    public function test_only_admins_with_permission_manage_coupons()
    {
        $this->get('/admin/coupons')->assertRedirect('/login');
        // Not staff: sent away from the admin panel.
        $this->actingAs(User::factory()->customer()->create())->get('/admin/coupons')->assertRedirect();
        $this->post('/admin/coupons', ['code' => 'HACK', 'type' => 'free'])->assertRedirect();
        $moderator = User::factory()->create();
        $moderator->assignRole(Role::Moderator->value);
        $this->actingAs($moderator)->get('/admin/coupons')->assertForbidden();
        $this->actingAs($moderator)->post('/admin/coupons', ['code' => 'HACK', 'type' => 'free'])->assertForbidden();
        $this->assertSame(0, Coupon::count());
    }

    public function test_admin_creates_and_switches_off_coupons()
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::Admin->value);
        $artist = User::factory()->create(['email' => 'nila@example.test']);

        $this->actingAs($admin)->get('/admin/coupons')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Coupons')->where('fee', 1000)->has('coupons.data', 0));

        $this->post('/admin/coupons', ['code' => 'bad_code!', 'type' => 'percent', 'value' => 150])
            ->assertSessionHasErrors(['code', 'value']);
        $this->post('/admin/coupons', ['code' => 'x', 'type' => 'free', 'email' => 'nobody@example.test'])
            ->assertSessionHasErrors(['code', 'email']);

        $this->post('/admin/coupons', [
            'code' => 'nila-free', 'type' => 'free', 'value' => 999, 'usage_limit' => 1, 'email' => 'NILA@example.test',
            'ends_at' => now()->addMonth()->format('Y-m-d\TH:i'),
        ])->assertSessionHasNoErrors();
        $coupon = Coupon::firstWhere('code', 'NILA-FREE');
        $this->assertSame('0.00', $coupon->value);
        $this->assertSame($artist->id, $coupon->user_id);
        $this->assertSame(Coupon::SCOPE_REGISTRATION, $coupon->scope);

        $this->post('/admin/coupons', ['code' => 'NILA-FREE', 'type' => 'free'])->assertSessionHasErrors('code');

        $this->patch("/admin/coupons/{$coupon->id}/active")->assertRedirect();
        $this->assertFalse($coupon->fresh()->is_active);
        $this->assertDatabaseHas('activity_log', ['subject_type' => $coupon->getMorphClass(), 'subject_id' => $coupon->id, 'event' => 'updated']);
    }
}
