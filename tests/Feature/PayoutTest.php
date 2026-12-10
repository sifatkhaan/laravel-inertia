<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\TransactionType;
use App\Models\ArtistProfile;
use App\Models\ArtistTransaction;
use App\Models\Payout;
use App\Models\User;
use App\Notifications\PayoutConfirmCode;
use App\Notifications\PayoutUpdate;
use App\Services\ArtistAgreement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** Artists withdrawing free money, and the team sending it by hand (step 4.2). */
class PayoutTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private ArtistProfile $artist;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::Admin->value);
        $this->artist = $this->artistWithMoney(3000);
    }

    private function artistWithMoney(float $free, float $held = 0, bool $checked = true, string $number = '01712345678'): ArtistProfile
    {
        $profile = ArtistProfile::factory()->approved()->create();
        $profile->user->assignRole(Role::Artist->value);
        app(ArtistAgreement::class)->accept($profile->user, $profile, $profile->display_name, request());
        $method = $profile->payoutMethods()->create(['type' => 'bkash', 'account_name' => 'Rafi Ahmed', 'account_number' => $number, 'is_default' => true]);
        if ($checked) {
            $method->forceFill(['verified_at' => now()->subDays(4)])->save();
        }
        ArtistTransaction::record($profile, TransactionType::Sale, $free, ['available_at' => now()->subDay()]);
        if ($held > 0) {
            ArtistTransaction::record($profile, TransactionType::Sale, $held, ['available_at' => now()->addDays(5)]);
        }

        return $profile;
    }

    private function asAdmin(?User $user = null): static
    {
        return $this->actingAs($user ?? $this->admin)->withSession(['auth.password_confirmed_at' => time()]);
    }

    private function available(ArtistProfile $artist): float
    {
        return app(\App\Services\Ledger::class)->summary($artist)['available'];
    }

    public function test_an_artist_withdraws_only_free_money_one_request_at_a_time_and_can_cancel(): void
    {
        $me = $this->artist->user;
        $this->actingAs($me)->post('/artist/earnings/withdraw', ['amount' => 100])->assertSessionHasErrors('amount'); // under ৳500
        $this->post('/artist/earnings/withdraw', ['amount' => 3000.01])->assertSessionHasErrors('amount');
        $this->post('/artist/earnings/withdraw', ['amount' => 2000])->assertSessionHasNoErrors();

        $payout = Payout::sole();
        $this->assertSame('requested', $payout->status->value);
        $this->assertEquals(1000, $this->available($this->artist));
        $this->assertSame("payout:{$payout->id}", ArtistTransaction::latest('id')->value('entry_key'));
        Notification::assertSentTo($this->admin, PayoutUpdate::class, fn ($n) => $n->event === PayoutUpdate::REQUESTED);
        Notification::assertNotSentTo($me, PayoutUpdate::class);
        // The artist sees only the masked account.
        $this->get('/artist/earnings')->assertOk()->assertDontSee('01712345678')
            ->assertInertia(fn ($page) => $page->where('account.number', '•••• 5678')->where('payouts.0.status', 'requested'));

        // One open request at a time.
        $this->post('/artist/earnings/withdraw', ['amount' => 600])->assertSessionHasErrors('amount');

        // Nobody else can cancel it.
        $other = $this->artistWithMoney(1000);
        $this->actingAs($other->user)->post("/artist/payouts/{$payout->id}/cancel")->assertNotFound();
        $this->actingAs($me)->post("/artist/payouts/{$payout->id}/cancel")->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $payout->fresh()->status->value);
        $this->assertEquals(3000, $this->available($this->artist));
        $this->post("/artist/payouts/{$payout->id}/cancel")->assertSessionHasErrors('payout');
        $this->assertEquals(3000, $this->available($this->artist)); // never given back twice
    }

    public function test_held_money_and_unchecked_accounts_cannot_be_withdrawn(): void
    {
        $held = $this->artistWithMoney(100, 5000);
        $this->actingAs($held->user)->post('/artist/earnings/withdraw', ['amount' => 600])->assertSessionHasErrors('amount');
        $unchecked = $this->artistWithMoney(5000, 0, false);
        $this->actingAs($unchecked->user)->post('/artist/earnings/withdraw', ['amount' => 600])->assertSessionHasErrors('amount');
        // Customers and staff without an artist profile can't ask.
        $this->actingAs(User::factory()->create())->post('/artist/earnings/withdraw', ['amount' => 600])->assertRedirect();
        $this->assertSame(0, Payout::count());
    }

    public function test_the_team_sends_it_records_the_transaction_id_or_returns_the_money(): void
    {
        $this->actingAs($this->artist->user)->post('/artist/earnings/withdraw', ['amount' => 2000]);
        $payout = Payout::sole();

        // Only people with the payouts permission, with a fresh password.
        $moderator = User::factory()->create();
        $moderator->assignRole(Role::Moderator->value);
        $this->asAdmin($moderator)->get('/admin/payouts')->assertForbidden();
        $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => 0])->get('/admin/payouts')->assertRedirect('/confirm-password');
        $this->asAdmin()->get('/admin/payouts')->assertOk()->assertDontSee('01712345678')
            ->assertInertia(fn ($page) => $page->where('open', 1)->where('payouts.data.0.account.number', '•••• 5678'));

        // The full number is fetched on purpose, logged, and never cached.
        $this->post("/admin/payouts/{$payout->id}/number")->assertOk()->assertJson(['number' => '01712345678'])->assertHeader('Cache-Control', 'no-store, private');
        $this->assertTrue(Activity::where('event', 'payout-number-viewed')->where('causer_id', $this->admin->id)->exists());

        // One team member takes it; another can't also mark it sent.
        $this->post("/admin/payouts/{$payout->id}/start")->assertSessionHasNoErrors();
        $second = User::factory()->create();
        $second->assignRole(Role::Admin->value);
        $this->asAdmin($second)->post("/admin/payouts/{$payout->id}/paid", ['reference' => 'ABCD1234'])->assertSessionHasErrors('reference');

        $this->asAdmin()->post("/admin/payouts/{$payout->id}/paid", ['reference' => 'x y <b>'])->assertSessionHasErrors('reference');
        $this->post("/admin/payouts/{$payout->id}/paid", ['reference' => 'trx-9jk4abcd12'])->assertSessionHasNoErrors();
        $payout->refresh();
        $this->assertSame('paid', $payout->status->value);
        $this->assertSame('TRX-9JK4ABCD12', $payout->external_reference);
        $this->assertSame($this->admin->id, $payout->processed_by);
        Notification::assertSentTo($this->artist->user, PayoutUpdate::class, fn ($n) => $n->event === PayoutUpdate::PAID);
        $this->post("/admin/payouts/{$payout->id}/number")->assertNotFound(); // closed: no more looks
        $this->post("/admin/payouts/{$payout->id}/reject", ['note' => 'Changed my mind'])->assertSessionHasErrors('payout');
        $this->assertEquals(1000, $this->available($this->artist));

        // A second request is turned down: the money comes back, and the same transaction ID can't be reused.
        $this->actingAs($this->artist->user)->post('/artist/earnings/withdraw', ['amount' => 1000])->assertSessionHasNoErrors();
        $next = Payout::latest('id')->first();
        $this->asAdmin()->post("/admin/payouts/{$next->id}/paid", ['reference' => 'TRX-9JK4ABCD12'])->assertSessionHasErrors('reference');
        $this->post("/admin/payouts/{$next->id}/reject", ['note' => 'x'])->assertSessionHasErrors('note');
        $this->post("/admin/payouts/{$next->id}/reject", ['note' => 'The account name does not match'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $next->fresh()->status->value);
        $this->assertEquals(1000, $this->available($this->artist));
        Notification::assertSentTo($this->artist->user, PayoutUpdate::class, fn ($n) => $n->event === PayoutUpdate::REJECTED);
        $this->actingAs($this->artist->user)->post("/artist/payouts/{$next->id}/cancel")->assertSessionHasErrors('payout');

        // Every email renders, without the full number.
        foreach ([[PayoutUpdate::REQUESTED, $this->admin], [PayoutUpdate::PAID, $this->artist->user], [PayoutUpdate::REJECTED, $this->artist->user]] as [$event, $to]) {
            $html = (string) (new PayoutUpdate($event, $event === PayoutUpdate::PAID ? $payout : $next->fresh()))->toMail($to)->render();
            $this->assertStringNotContainsString('01712345678', $html);
            $event === PayoutUpdate::REJECTED || $this->assertStringContainsString('5678', $html);
        }
    }

    /** Runs the daily job and returns the code emailed to this artist. */
    private function scheduleAndGetCode(ArtistProfile $artist): ?string
    {
        $code = null;
        $this->artisan('payouts:auto')->assertSuccessful();
        Notification::assertSentTo($artist->user, PayoutConfirmCode::class, function ($n) use (&$code) {
            $code = (fn () => $this->code)->call($n);

            return true;
        });

        return $code;
    }

    public function test_free_money_is_set_aside_automatically_and_sent_sooner_with_the_emailed_code(): void
    {
        $me = $this->artist->user;
        $code = $this->scheduleAndGetCode($this->artist);
        $payout = Payout::sole();
        $this->assertSame('scheduled', $payout->status->value);
        $this->assertTrue($payout->automatic);
        $this->assertEquals(3000, $payout->amount);
        $this->assertEquals(0, $this->available($this->artist));
        $this->assertNotSame($code, $payout->confirm_code); // only a hash is kept
        $this->assertArrayNotHasKey('confirm_code', $payout->toArray());
        // The code email names only the masked account.
        $mail = (string) (new PayoutConfirmCode($payout, $code))->toMail($me)->render();
        $this->assertStringContainsString($code, $mail);
        $this->assertStringNotContainsString('01712345678', $mail);
        // The team can't send it yet, or see the full number.
        $this->asAdmin()->post("/admin/payouts/{$payout->id}/start")->assertSessionHasErrors('payout');
        $this->post("/admin/payouts/{$payout->id}/number")->assertNotFound();
        // Running the job again sets up nothing more.
        $this->artisan('payouts:auto')->assertSuccessful();
        $this->assertSame(1, Payout::count());

        // Someone else can't confirm it; a wrong code counts; the right one sends it to the team.
        $other = $this->artistWithMoney(100);
        $this->actingAs($other->user)->post("/artist/payouts/{$payout->id}/confirm", ['code' => $code])->assertNotFound();
        $this->actingAs($me)->post("/artist/payouts/{$payout->id}/confirm", ['code' => $code === '123456' ? '654321' : '123456'])->assertSessionHasErrors('code');
        $this->assertSame(1, $payout->fresh()->confirm_attempts);
        $this->post("/artist/payouts/{$payout->id}/confirm", ['code' => $code])->assertSessionHasNoErrors();
        $payout->refresh();
        $this->assertSame('requested', $payout->status->value);
        $this->assertNull($payout->confirm_code);
        Notification::assertSentTo($this->admin, PayoutUpdate::class, fn ($n) => $n->event === PayoutUpdate::REQUESTED);
        $this->asAdmin()->post("/admin/payouts/{$payout->id}/paid", ['reference' => 'AUTO123'])->assertSessionHasNoErrors();
        $this->assertSame('paid', $payout->fresh()->status->value);
    }

    public function test_too_many_wrong_codes_lock_the_code_but_it_still_goes_ahead_when_the_time_is_up(): void
    {
        $code = $this->scheduleAndGetCode($this->artist);
        $payout = Payout::sole();
        $wrong = $code === '111111' ? '222222' : '111111';
        $this->actingAs($this->artist->user);
        foreach (range(1, 5) as $i) {
            $this->post("/artist/payouts/{$payout->id}/confirm", ['code' => $wrong]);
            $this->travel(13)->seconds(); // past the per-minute limit
        }
        $this->post("/artist/payouts/{$payout->id}/confirm", ['code' => $code])->assertSessionHasErrors('code');
        $this->assertSame('scheduled', $payout->fresh()->status->value);

        $this->artisan('payouts:auto --release-only')->assertSuccessful();
        $this->assertSame('scheduled', $payout->fresh()->status->value); // not yet
        $this->travel(49)->hours();
        $this->artisan('payouts:auto --release-only')->assertSuccessful();
        $this->assertSame('requested', $payout->fresh()->status->value);
    }

    public function test_the_artist_can_stop_it_which_turns_automatic_withdrawals_off(): void
    {
        $this->scheduleAndGetCode($this->artist);
        $payout = Payout::sole();
        $this->actingAs($this->artistWithMoney(100, 0, true, '01900000009')->user)->post("/artist/payouts/{$payout->id}/stop")->assertNotFound();
        $this->actingAs($this->artist->user)->post("/artist/payouts/{$payout->id}/stop")->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $payout->fresh()->status->value);
        $this->assertEquals(3000, $this->available($this->artist));
        $this->assertFalse($this->artist->fresh()->auto_payout);
        $this->post("/artist/payouts/{$payout->id}/stop")->assertSessionHasErrors('payout');
        $this->assertEquals(3000, $this->available($this->artist)); // never given back twice
        $this->artisan('payouts:auto')->assertSuccessful();
        $this->assertSame(1, Payout::count()); // off now
        // Turned back on, it is set up again at the next run.
        $this->post('/artist/earnings/automatic', ['on' => true])->assertSessionHasNoErrors();
        $this->artisan('payouts:auto')->assertSuccessful();
        $this->assertSame(2, Payout::count());
    }

    public function test_risky_accounts_are_never_paid_automatically(): void
    {
        $this->artist->update(['auto_payout' => false]);
        // Account checked only just now: waits for the cool-down.
        $fresh = $this->artistWithMoney(2000, 0, true, '01811111111');
        $fresh->payoutMethods()->update(['verified_at' => now()->subHour()]);
        // Not checked.
        $this->artistWithMoney(2000, 0, false, '01822222222');
        // The same account number as another artist's.
        $this->artistWithMoney(2000, 0, true, '01712345678');
        // Under the minimum, the rest still held.
        $this->artistWithMoney(300, 5000, true, '01833333333');
        $this->artisan('payouts:auto')->assertSuccessful();
        $this->assertSame(0, Payout::count());
        $good = $this->artistWithMoney(2000, 0, true, '01844444444');
        $this->artisan('payouts:auto')->assertSuccessful();
        $this->assertSame([$good->id], Payout::pluck('artist_profile_id')->all());

        // If the account changes before the time is up, it is stopped and the money goes back.
        $payout = Payout::sole();
        $good->payoutMethods()->first()->update(['account_number' => '01855555555']); // clears the check
        $this->travel(49)->hours();
        $this->artisan('payouts:auto --release-only')->assertSuccessful();
        $this->assertSame('cancelled', $payout->fresh()->status->value);
        $this->assertEquals(2000, $this->available($good));
    }
}
