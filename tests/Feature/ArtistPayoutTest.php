<?php

namespace Tests\Feature;

use App\Enums\ArtistStatus;
use App\Models\ArtistProfile;
use App\Models\PayoutMethod;
use App\Models\User;
use App\Notifications\PayoutDetailsChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** Payout details (step 1.2) and the security around them. */
class ArtistPayoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('originals');
        Notification::fake();
    }

    private function photo(): UploadedFile
    {
        $image = imagecreatetruecolor(600, 600);
        ob_start();
        imagejpeg($image);

        return UploadedFile::fake()->createWithContent('work.jpg', ob_get_clean());
    }

    /** An applicant who has done profile and samples, with the password just confirmed. */
    private function applicant(string $name = 'Nila Rahman'): User
    {
        $user = User::factory()->customer()->create(['name' => $name, 'password' => 'secret123']);
        $this->actingAs($user)->post('/artist/apply/profile', [
            'display_name' => $name, 'bio' => str_repeat('I paint rivers and boats in ink. ', 3),
            'division' => 'Dhaka', 'district' => 'Gazipur',
        ]);
        $this->post('/artist/apply/media', ['collection' => 'photo', 'file' => $this->photo()]);
        foreach (range(1, 3) as $i) {
            $this->post('/artist/apply/media', ['collection' => 'portfolio', 'file' => $this->photo()]);
        }
        $this->withSession(['auth.password_confirmed_at' => time()]);

        return $user;
    }

    private function profileOf(User $user): ArtistProfile
    {
        return ArtistProfile::where('user_id', $user->id)->firstOrFail();
    }

    public function test_password_must_be_entered_again_before_payout_details()
    {
        $user = User::factory()->customer()->create(['password' => 'secret123']);
        $this->actingAs($user)->get('/artist/apply/payout')->assertRedirect(route('password.confirm'));
        $this->post('/artist/apply/payout', ['type' => 'bkash'])->assertRedirect(route('password.confirm'));

        $this->post('/confirm-password', ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->post('/confirm-password', ['password' => 'secret123'])->assertRedirect(route('artist.apply.payout'));
    }

    public function test_a_fresh_log_in_counts_as_confirmation_but_only_for_15_minutes()
    {
        $user = User::factory()->customer()->create(['password' => 'secret123']);
        $this->post('/login', ['login' => $user->email, 'password' => 'secret123']);
        $this->get('/artist/apply/payout')->assertRedirect(route('artist.apply.profile')); // allowed in; no profile yet

        $this->travel(16)->minutes();
        $this->get('/artist/apply/payout')->assertRedirect(route('password.confirm'));
    }

    public function test_wallet_number_is_encrypted_masked_and_the_artist_is_told()
    {
        $user = $this->applicant();

        $this->post('/artist/apply/payout', ['type' => 'bkash', 'account_name' => 'Nila Rahman', 'account_number' => '+880 1712-345678'])
            ->assertRedirect(route('artist.apply.agreement'));

        $method = $this->profileOf($user)->payoutMethods()->firstOrFail();
        $this->assertSame('01712345678', $method->account_number);
        $this->assertSame('5678', $method->account_last4);
        $raw = DB::table('payout_methods')->where('id', $method->id)->value('account_number');
        $this->assertStringNotContainsString('345678', $raw);
        $this->assertNull($method->verified_at);

        Notification::assertSentTo($user, PayoutDetailsChanged::class);

        // The browser only ever gets the last 4 digits.
        $response = $this->get('/artist/apply/payout')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('profile.payout.masked_number', '•••• 5678')->missing('profile.payout.account_number'));
        $this->assertStringNotContainsString('01712345678', $response->getContent());
    }

    public function test_account_numbers_never_reach_the_activity_log()
    {
        $user = $this->applicant();
        $this->post('/artist/apply/payout', ['type' => 'nagad', 'account_name' => 'Nila', 'account_number' => '01812345678']);

        $logged = Activity::where('subject_type', (new PayoutMethod)->getMorphClass())->firstOrFail();
        $this->assertSame('5678', $logged->properties['attributes']['account_last4']);
        $this->assertStringNotContainsString('01812345678', $logged->properties->toJson());
    }

    public function test_rules_for_wallets_and_banks()
    {
        $this->applicant();

        $this->post('/artist/apply/payout', ['type' => 'bkash', 'account_name' => 'Nila', 'account_number' => '12345'])
            ->assertSessionHasErrors('account_number');
        $this->post('/artist/apply/payout', ['type' => 'paypal', 'account_name' => 'Nila', 'account_number' => '01712345678'])
            ->assertSessionHasErrors('type');
        $this->post('/artist/apply/payout', ['type' => 'bank', 'account_name' => 'Nila', 'account_number' => '0123 4567 8901', 'bank_name' => 'Sonali Bank'])
            ->assertSessionHasErrors(['branch_name', 'routing_number']);
        $this->post('/artist/apply/payout', [
            'type' => 'bank', 'account_name' => 'Nila', 'account_number' => '0123 4567 8901',
            'bank_name' => 'Sonali Bank', 'branch_name' => 'Motijheel', 'routing_number' => '200274224',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('payout_methods', 1);
    }

    public function test_saved_number_is_kept_when_left_empty_but_a_new_kind_needs_a_number()
    {
        $user = $this->applicant();
        $this->post('/artist/apply/payout', ['type' => 'bkash', 'account_name' => 'Nila', 'account_number' => '01712345678']);
        Notification::fake();

        $this->post('/artist/apply/payout', ['type' => 'bkash', 'account_name' => 'Nila', 'account_number' => ''])->assertSessionHasNoErrors();
        $this->assertSame('01712345678', $this->profileOf($user)->payoutMethods()->first()->account_number);
        Notification::assertNothingSent(); // nothing about the account changed

        $this->post('/artist/apply/payout', ['type' => 'rocket', 'account_name' => 'Nila', 'account_number' => ''])
            ->assertSessionHasErrors('account_number');
    }

    public function test_the_same_account_used_by_two_artists_is_detected()
    {
        $first = $this->applicant('Nila');
        $this->post('/artist/apply/payout', ['type' => 'bkash', 'account_name' => 'Nila', 'account_number' => '01712345678']);

        $second = $this->applicant('Rafi');
        $this->post('/artist/apply/payout', ['type' => 'nagad', 'account_name' => 'Rafi', 'account_number' => '01712345678']);

        $method = $this->profileOf($second)->payoutMethods()->first();
        $this->assertSame(1, $method->duplicates()->count());
        $this->assertTrue($method->duplicates()->first()->artist->is($this->profileOf($first)));
    }

    public function test_payout_details_are_locked_once_the_application_is_sent()
    {
        $user = $this->applicant();
        $this->post('/artist/apply/payout', ['type' => 'bkash', 'account_name' => 'Nila', 'account_number' => '01712345678']);
        $this->profileOf($user)->forceFill(['status' => ArtistStatus::PendingReview])->save();

        $this->post('/artist/apply/payout', ['type' => 'bkash', 'account_name' => 'Thief', 'account_number' => '01999999999'])->assertForbidden();
        $this->assertSame('01712345678', $this->profileOf($user)->payoutMethods()->first()->account_number);
    }

    public function test_status_and_owner_cannot_be_set_from_the_form()
    {
        $user = User::factory()->customer()->create();
        $other = User::factory()->customer()->create();

        $this->actingAs($user)->post('/artist/apply/profile', [
            'display_name' => 'Nila', 'bio' => str_repeat('I paint rivers and boats in ink. ', 3),
            'division' => 'Dhaka', 'district' => 'Gazipur',
            'status' => 'approved', 'user_id' => $other->id, 'commission_rate' => 0, 'is_featured' => true,
        ]);

        $profile = $this->profileOf($user);
        $this->assertSame(ArtistStatus::Draft, $profile->status);
        $this->assertNull($profile->commission_rate);
        $this->assertFalse($profile->is_featured);
        $this->assertNull($other->artistProfile()->first());
    }

    public function test_security_headers_are_sent()
    {
        $this->get('/')->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeaderMissing('X-Powered-By');

        $this->actingAs(User::factory()->create())->get('/')->assertHeader('Cache-Control', 'no-store, private');
    }
}
