<?php

namespace Tests\Feature;

use App\Enums\ArtistStatus;
use App\Enums\Role;
use App\Models\ArtistProfile;
use App\Models\Coupon;
use App\Models\User;
use App\Notifications\ArtistStatusChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** Admin review of artists (step 1.5): approve, send back, suspend, fee and commission. */
class AdminArtistReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function photo(int $width = 1000, int $height = 640): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, $width, $height, imagecolorallocate($image, 160, 110, 80));
        ob_start();
        imagejpeg($image, null, 85);

        return UploadedFile::fake()->createWithContent('photo.jpg', ob_get_clean());
    }

    /** An artist who has sent a full application, optionally with a coupon. */
    private function sentApplication(string $name = 'Nila Rahman', ?string $coupon = null, string $wallet = '01712345678'): ArtistProfile
    {
        $user = User::factory()->customer()->create(['name' => $name]);
        $this->actingAs($user)->post('/artist/apply/profile', [
            'display_name' => $name, 'bio' => str_repeat('I paint rivers and boats in ink. ', 3), 'division' => 'Dhaka', 'district' => 'Gazipur',
        ]);
        foreach (['photo', 'portfolio', 'portfolio', 'portfolio'] as $collection) {
            $this->post('/artist/apply/media', ['collection' => $collection, 'file' => $this->photo(800, 600)]);
        }
        $this->withSession(['auth.password_confirmed_at' => time()]);
        $this->post('/artist/apply/payout', ['type' => 'bkash', 'account_name' => $name, 'account_number' => $wallet]);
        $this->post('/artist/apply/identity', [
            'nid_number' => '1990123456789', 'name_on_nid' => $name, 'date_of_birth' => '1990-05-17',
            'front' => $this->photo(), 'back' => $this->photo(),
        ]);
        if ($coupon) {
            $this->post('/artist/apply/fee/coupon', ['coupon' => $coupon]);
        }
        $this->post('/artist/apply/fee');
        $this->post('/artist/apply/agreement', ['accepted' => '1', 'signed_name' => $name])->assertRedirect(route('artist.apply.status'));

        return ArtistProfile::where('user_id', $user->id)->firstOrFail();
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['name' => 'Admin']);
        $admin->assignRole(Role::Admin->value);
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);

        return $admin;
    }

    public function test_only_staff_who_manage_artists_get_in_and_the_review_asks_for_the_password()
    {
        $profile = $this->sentApplication();

        $this->actingAs($profile->user)->get('/admin/artists')->assertRedirect(); // not staff
        $moderator = User::factory()->create();
        $moderator->assignRole(Role::Moderator->value);
        $this->actingAs($moderator)->get('/admin/artists')->assertForbidden();
        $this->post("/admin/artists/{$profile->id}/approve", ['fee' => 'waive'])->assertForbidden();

        $admin = User::factory()->create();
        $admin->assignRole(Role::Admin->value);
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => null]);
        $this->get('/admin/artists')->assertOk();
        $this->get("/admin/artists/{$profile->id}")->assertRedirect(route('password.confirm'));
        $this->post("/admin/artists/{$profile->id}/approve", ['fee' => 'waive'])->assertRedirect(route('password.confirm'));
        $this->assertSame(ArtistStatus::PendingReview, $profile->fresh()->status);
    }

    public function test_list_shows_waiting_applications_with_counts_and_search()
    {
        $nila = $this->sentApplication('Nila Rahman');
        $this->sentApplication('Rafi Ahmed', wallet: '01812345678');
        $this->admin();

        $this->get('/admin/artists')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Artists/Index')->where('filters.status', 'pending_review')
            ->has('artists.data', 2)->where('counts.pending_review', 2)
            ->where('artists.data.0.fee.amount_due', 1000));

        $this->get('/admin/artists?q=nila')->assertInertia(fn (Assert $page) => $page
            ->has('artists.data', 1)->where('artists.data.0.id', $nila->id));
        $this->get('/admin/artists?q=%25')->assertInertia(fn (Assert $page) => $page->has('artists.data', 0)); // % is not a wildcard
        $this->get('/admin/artists?status=approved')->assertInertia(fn (Assert $page) => $page->has('artists.data', 0));
    }

    public function test_review_page_never_contains_full_account_or_nid_numbers()
    {
        $profile = $this->sentApplication();
        $this->admin();

        $response = $this->get("/admin/artists/{$profile->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Artists/Show')
            ->where('payout.masked_number', '•••• 5678')
            ->where('identity.masked_number', '•••• 6789')
            ->where('identity.date_of_birth', '1990-05-17')
            ->where('fee.amount_due', 1000)
            ->where('agreement.signed_name', 'Nila Rahman'));
        $html = $response->getContent();
        $this->assertStringNotContainsString('01712345678', $html);
        $this->assertStringNotContainsString('1990123456789', $html);
        $this->assertStringNotContainsString('.enc', $html); // no file paths
    }

    public function test_opening_an_nid_photo_is_logged()
    {
        $profile = $this->sentApplication();
        $admin = $this->admin();

        $this->get("/admin/artists/{$profile->id}/identity/front")->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')->assertHeader('Cache-Control', 'no-store, private');
        $this->get("/admin/artists/{$profile->id}/identity/selfie")->assertNotFound();

        $log = Activity::where('log_name', 'security')->where('event', 'nid viewed')->sole();
        $this->assertSame($admin->id, $log->causer_id);
        $this->assertSame('front', $log->properties['side']);
    }

    public function test_approving_makes_an_artist_marks_checks_and_waives_the_fee()
    {
        $profile = $this->sentApplication();
        $admin = $this->admin();

        $this->post("/admin/artists/{$profile->id}/approve", ['commission_rate' => 18, 'fee' => 'waive', 'fee_note' => 'First 50 artists'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $profile->refresh();
        $this->assertSame(ArtistStatus::Approved, $profile->status);
        $this->assertSame('18.00', $profile->commission_rate);
        $this->assertSame($admin->id, $profile->reviewed_by);
        $this->assertTrue($profile->user->fresh()->hasRole(Role::Artist->value));
        $this->assertSame('verified', $profile->verification->status);
        $this->assertNotNull($profile->payoutMethods()->first()->verified_at);

        $fee = $profile->registration()->first();
        $this->assertSame('waived', $fee->status->value);
        $this->assertSame('0.00', $fee->amount_due);
        $this->assertSame($admin->id, $fee->waived_by);
        $this->assertSame('First 50 artists', $fee->waiver_note);

        Notification::assertSentTo($profile->user, ArtistStatusChanged::class, fn ($n) => $n->event === ArtistStatusChanged::APPROVED);

        // Deciding twice is not possible.
        $this->post("/admin/artists/{$profile->id}/reject", ['reason' => 'Changed my mind about it.'])->assertSessionHasErrors('status');
        $this->assertSame(ArtistStatus::Approved, $profile->fresh()->status);
    }

    public function test_fee_can_be_lowered_or_left_due_but_never_above_what_is_owed()
    {
        Coupon::create(['code' => 'HALF', 'scope' => 'registration', 'type' => 'percent', 'value' => 50, 'is_active' => true]);
        $withCoupon = $this->sentApplication('Nila Rahman', 'HALF');
        $plain = $this->sentApplication('Rafi Ahmed', wallet: '01812345678');
        $this->admin();

        // ৳500 is owed after the coupon: asking for more, or below ৳1, is refused.
        $this->post("/admin/artists/{$withCoupon->id}/approve", ['fee' => 'discount', 'amount_due' => 600])->assertSessionHasErrors('amount_due');
        $this->post("/admin/artists/{$withCoupon->id}/approve", ['fee' => 'discount', 'amount_due' => 0])->assertSessionHasErrors('amount_due');
        $this->post("/admin/artists/{$withCoupon->id}/approve", ['fee' => 'discount', 'amount_due' => 300])->assertSessionHasNoErrors();
        $fee = $withCoupon->registration()->first();
        $this->assertSame('300.00', $fee->amount_due);
        $this->assertSame('700.00', $fee->discount);
        $this->assertSame('discounted', $fee->status->value);

        $this->post("/admin/artists/{$plain->id}/approve", ['fee' => 'later'])->assertSessionHasNoErrors();
        $fee = $plain->registration()->first();
        $this->assertSame('1000.00', $fee->amount_due);
        $this->assertSame('due', $fee->status->value);
        $this->assertNull($fee->waived_by);

        // Changed later: waived after all.
        $this->put("/admin/artists/{$plain->id}/fee", ['fee' => 'waive'])->assertSessionHasNoErrors();
        $this->assertSame('waived', $plain->registration()->first()->status->value);
    }

    public function test_commission_cannot_go_below_the_minimum()
    {
        $profile = $this->sentApplication();
        $this->admin();

        $this->post("/admin/artists/{$profile->id}/approve", ['commission_rate' => 10, 'fee' => 'later'])->assertSessionHasErrors('commission_rate');
        $this->assertSame(ArtistStatus::PendingReview, $profile->fresh()->status);

        $this->post("/admin/artists/{$profile->id}/approve", ['commission_rate' => '', 'fee' => 'later'])->assertSessionHasNoErrors();
        $this->assertNull($profile->fresh()->commission_rate); // the default rate
        $this->assertEquals(15, $profile->fresh()->effectiveCommissionRate());

        $this->put("/admin/artists/{$profile->id}/commission", ['commission_rate' => 14.5])->assertSessionHasErrors('commission_rate');
        $this->put("/admin/artists/{$profile->id}/commission", ['commission_rate' => 20])->assertSessionHasNoErrors();
        $this->assertSame('20.00', $profile->fresh()->commission_rate);
        $this->assertDatabaseHas('activity_log', ['subject_id' => $profile->id, 'subject_type' => $profile->getMorphClass(), 'event' => 'updated']);
    }

    public function test_sending_back_needs_a_reason_and_lets_the_artist_try_again()
    {
        $profile = $this->sentApplication();
        $this->admin();

        $this->post("/admin/artists/{$profile->id}/reject", ['reason' => 'short'])->assertSessionHasErrors('reason');
        $this->post("/admin/artists/{$profile->id}/reject", ['reason' => 'The work samples are photos of prints, not originals.'])
            ->assertSessionHasNoErrors();

        $profile->refresh();
        $this->assertSame(ArtistStatus::Rejected, $profile->status);
        $this->assertTrue($profile->isEditable());
        $this->assertFalse($profile->user->hasRole(Role::Artist->value));
        Notification::assertSentTo($profile->user, ArtistStatusChanged::class,
            fn ($n) => $n->event === ArtistStatusChanged::REJECTED && str_contains($n->reason, 'prints'));

        $this->actingAs($profile->user)->get('/artist/apply/status')->assertInertia(fn (Assert $page) => $page
            ->where('profile.status', 'rejected')->where('profile.rejection_reason', 'The work samples are photos of prints, not originals.'));
    }

    public function test_suspending_takes_artist_rights_away_and_reinstating_gives_them_back()
    {
        $profile = $this->sentApplication();
        $this->admin();
        $this->post("/admin/artists/{$profile->id}/suspend", ['reason' => 'Not approved yet, cannot suspend.'])->assertSessionHasErrors('status');

        $this->post("/admin/artists/{$profile->id}/approve", ['fee' => 'later']);
        $this->post("/admin/artists/{$profile->id}/suspend", ['reason' => 'Sold a copy as an original.'])->assertSessionHasNoErrors();
        $profile->refresh();
        $this->assertSame(ArtistStatus::Suspended, $profile->status);
        $this->assertFalse($profile->user->fresh()->hasRole(Role::Artist->value));

        $this->actingAs($profile->user)->get('/artist/apply/status')->assertInertia(fn (Assert $page) => $page
            ->where('profile.status', 'suspended')->where('profile.suspension_reason', 'Sold a copy as an original.'));

        $this->admin();
        $this->post("/admin/artists/{$profile->id}/reinstate")->assertSessionHasNoErrors();
        $profile->refresh();
        $this->assertSame(ArtistStatus::Approved, $profile->status);
        $this->assertNull($profile->suspension_reason);
        $this->assertTrue($profile->user->fresh()->hasRole(Role::Artist->value));
        Notification::assertSentToTimes($profile->user, ArtistStatusChanged::class, 3);
    }

    public function test_the_decision_email_reads_well()
    {
        $user = User::factory()->create(['name' => 'Nila']);
        $mail = (new ArtistStatusChanged(ArtistStatusChanged::REJECTED, 'Blurry photos.'))->toMail($user);
        $this->assertContains('Blurry photos.', $mail->introLines);
        $this->assertSame(route('artist.apply.resume'), $mail->actionUrl);
    }
}
