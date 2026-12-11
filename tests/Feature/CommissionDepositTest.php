<?php

namespace Tests\Feature;

use App\Enums\ArtworkStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Enums\TransactionType;
use App\Models\ArtistProfile;
use App\Models\ArtistTransaction;
use App\Models\Artwork;
use App\Models\CommissionRequest;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\CommissionDepositForStaff;
use App\Notifications\CommissionUpdate;
use App\Services\ArtistAgreement;
use App\Services\CommissionDesk;
use App\Services\Shipping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** The advance on custom artworks: paid, checked by the team, taken off at checkout, or sent back or kept. */
class CommissionDepositTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $buyer;

    private ArtistProfile $artist;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Shipping::forgetRates();
        Setting::set('order.cod_max_amount', 100000);
        Setting::set('commission.deposit_percent', 10);
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::Admin->value);
        $this->buyer = User::factory()->create(['name' => 'Rumi Akter']);
        $this->buyer->addresses()->create([
            'recipient_name' => 'Rumi Akter', 'phone' => '01712345678', 'division' => 'Dhaka', 'district' => 'Dhaka',
            'address_line' => 'House 12, Road 5', 'is_default' => true,
        ]);
        $this->artist = ArtistProfile::factory()->approved()->create(['accepts_commissions' => true]);
        $this->artist->user->assignRole(Role::Artist->value);
        app(ArtistAgreement::class)->accept($this->artist->user, $this->artist, $this->artist->display_name, request());
    }

    /** A request with an accepted price of ৳10,000: the advance is ৳1,000. */
    private function accepted(): CommissionRequest
    {
        $this->actingAs($this->buyer)->post("/artists/{$this->artist->slug}/custom", ['brief' => 'A painting of our village pond at sunset, warm colours please.', 'budget' => 10000])->assertSessionHasNoErrors();
        $request = CommissionRequest::sole();
        $this->actingAs($this->artist->user)->post("/artist/commissions/{$request->id}/quote", ['price' => 10000, 'days' => 14])->assertSessionHasNoErrors();
        $this->actingAs($this->buyer)->post("/custom-requests/{$request->id}/accept")->assertSessionHasNoErrors();

        return $request->fresh();
    }

    private function pay(CommissionRequest $r, string $trx = 'ADV12345678')
    {
        return $this->actingAs($this->buyer)->post("/custom-requests/{$r->id}/advance", ['method' => 'manual_bkash', 'sender_number' => '01712345678', 'transaction_id' => $trx]);
    }

    private function asTeam(User $user = null)
    {
        return $this->actingAs($user ?? $this->admin)->withSession(['auth.password_confirmed_at' => now()->unix()]);
    }

    /** Paid and checked: the artist is making it. */
    private function making(): CommissionRequest
    {
        $r = $this->accepted();
        $this->pay($r, 'ADV' . random_int(10000000, 99999999))->assertSessionHasNoErrors();
        $this->asTeam()->post("/admin/advances/{$r->id}/verify", ['amount' => 1000])->assertSessionHasNoErrors();

        return $r->fresh();
    }

    public function test_the_advance_is_checked_before_the_artist_starts_and_comes_off_at_checkout(): void
    {
        $r = $this->accepted();
        $this->assertSame(CommissionRequest::DEPOSIT, $r->status);
        $this->assertEquals(1000, $r->deposit_amount);
        Notification::assertSentTo($this->artist->user, CommissionUpdate::class, fn ($n) => $n->event === CommissionUpdate::ACCEPTED_DEPOSIT);

        // Not started yet: the artist can't link a piece.
        $piece = Artwork::factory()->create(['artist_profile_id' => $this->artist->id, 'status' => ArtworkStatus::Draft]);
        $piece->variants()->create(['type' => 'original', 'label' => 'Original', 'price' => 1, 'stock' => 1, 'is_active' => true]);
        $this->actingAs($this->artist->user)->post("/artist/commissions/{$r->id}/attach", ['artwork_id' => $piece->id])->assertSessionHasErrors('request');

        // The customer sends it; a bad or used transaction ID is refused.
        $this->pay($r, 'bad id')->assertSessionHasErrors('transaction_id');
        $this->pay($r)->assertSessionHasNoErrors();
        $this->pay($r, 'ADV87654321')->assertSessionHasErrors('request');
        Notification::assertSentTo($this->admin, CommissionDepositForStaff::class);
        $this->actingAs($this->buyer)->post("/custom-requests/{$r->id}/cancel")->assertSessionHasErrors('request');

        // Only the team checks it, with the exact amount; a customer or stranger can't.
        $this->actingAs($this->buyer)->withSession(['auth.password_confirmed_at' => now()->unix()])->post("/admin/advances/{$r->id}/verify", ['amount' => 1000])->assertRedirect();
        $this->assertSame(CommissionRequest::DEPOSIT, $r->fresh()->status);
        $this->asTeam()->get('/admin/advances')->assertOk()->assertInertia(fn ($page) => $page->component('Admin/CommissionDeposits')->has('toCheck', 1));
        $this->asTeam()->post("/admin/advances/{$r->id}/verify", ['amount' => 900])->assertSessionHasErrors('amount');

        // Not found: the customer may send it again.
        $this->asTeam()->post("/admin/advances/{$r->id}/reject", ['reason' => 'Not in the statement'])->assertSessionHasNoErrors();
        Notification::assertSentTo($this->buyer, CommissionUpdate::class, fn ($n) => $n->event === CommissionUpdate::DEPOSIT_NOT_FOUND);
        $this->pay($r, 'ADV87654321')->assertSessionHasNoErrors();
        $this->asTeam()->post("/admin/advances/{$r->id}/verify", ['amount' => 1000])->assertSessionHasNoErrors();
        $r->refresh();
        $this->assertSame(CommissionRequest::MAKING, $r->status);
        Notification::assertSentTo($this->artist->user, CommissionUpdate::class, fn ($n) => $n->event === CommissionUpdate::ACCEPTED);
        Notification::assertSentTo($this->buyer, CommissionUpdate::class, fn ($n) => $n->event === CommissionUpdate::DEPOSIT_RECEIVED);

        // Made, approved, bought: the advance comes off, and its payment moves onto the order.
        $this->actingAs($this->artist->user)->post("/artist/commissions/{$r->id}/attach", ['artwork_id' => $piece->id])->assertSessionHasNoErrors();
        $piece->forceFill(['status' => ArtworkStatus::Approved, 'published_at' => now()])->save();
        CommissionDesk::approved($piece->fresh());
        $this->actingAs($this->buyer)->post('/cart/items', ['variant_id' => $piece->variants()->value('id')])->assertSessionHasNoErrors();
        $page = $this->get('/checkout')->viewData('page')['props'];
        $this->assertEquals(1000, $page['deposit']);
        $this->post('/checkout', ['address_id' => $this->buyer->addresses()->value('id'), 'method' => 'cod', 'expected_total' => $page['cart']['total']])->assertSessionHasNoErrors();

        $order = Order::sole();
        $this->assertEquals(1000, $order->deposit_total);
        $this->assertEquals(10000, $order->subtotal);
        $payments = $order->payments()->orderBy('id')->get();
        $this->assertCount(2, $payments);
        $this->assertSame(PaymentStatus::Success, $payments[0]->status);
        $this->assertEquals(1000, $payments[0]->amount);
        $this->assertEqualsWithDelta((float) $order->grand_total - 1000, (float) $payments[1]->amount, 0.001);
        $this->assertSame(CommissionRequest::DEPOSIT_APPLIED, $r->fresh()->deposit_outcome);
        $this->assertSame(0, Payment::where('payable_type', $r->getMorphClass())->where('status', PaymentStatus::Success->value)->count());
    }

    public function test_the_advance_goes_back_when_the_artist_stops_or_the_customer_cancels_in_time(): void
    {
        $r = $this->making();
        $this->actingAs($this->artist->user)->post("/artist/commissions/{$r->id}/withdraw", ['note' => 'I am unwell'])->assertSessionHasNoErrors();
        $this->assertSame(CommissionRequest::DEPOSIT_REFUND_DUE, $r->fresh()->deposit_outcome);
        Notification::assertSentTo($this->admin, CommissionDepositForStaff::class, fn ($n) => $n->refund);

        // Only someone who sends money records it, with a real transaction ID.
        $this->asTeam()->post("/admin/advances/{$r->id}/refund", ['reference' => 'x'])->assertSessionHasErrors('reference');
        $this->asTeam()->post("/admin/advances/{$r->id}/refund", ['reference' => 'REF12345678'])->assertSessionHasNoErrors();
        $r->refresh();
        $this->assertSame(CommissionRequest::DEPOSIT_REFUNDED, $r->deposit_outcome);
        $this->assertSame('REF12345678', $r->deposit_refund_reference);
        $this->assertSame(PaymentStatus::Refunded, $r->payments()->sole()->status);
        Notification::assertSentTo($this->buyer, CommissionUpdate::class, fn ($n) => $n->event === CommissionUpdate::DEPOSIT_REFUNDED);
        $this->asTeam()->post("/admin/advances/{$r->id}/refund", ['reference' => 'REF12345679'])->assertSessionHasErrors('request');
        $this->assertSame(0, ArtistTransaction::count());

        // A customer who cancels within a day also gets it back.
        CommissionRequest::query()->delete();
        $r = $this->making();
        $this->actingAs($this->buyer)->post("/custom-requests/{$r->id}/cancel")->assertSessionHasNoErrors();
        $this->assertSame(CommissionRequest::DEPOSIT_REFUND_DUE, $r->fresh()->deposit_outcome);
    }

    public function test_a_late_cancel_leaves_the_advance_with_the_artist_less_commission(): void
    {
        $r = $this->making();
        $this->travel(CommissionDesk::DEPOSIT_GRACE_HOURS + 1)->hours();
        $this->actingAs($this->buyer)->post("/custom-requests/{$r->id}/cancel")->assertSessionHasNoErrors();
        $r->refresh();
        $this->assertSame(CommissionRequest::DEPOSIT_KEPT, $r->deposit_outcome);
        $this->assertEquals(1000, ArtistTransaction::where('type', TransactionType::Sale->value)->sum('amount'));
        $commission = -1 * (float) ArtistTransaction::where('type', TransactionType::Commission->value)->sum('amount');
        $this->assertGreaterThan(0, $commission);
        $this->assertLessThan(1000, $commission);
        $this->actingAs($this->buyer)->post("/custom-requests/{$r->id}/cancel")->assertSessionHasErrors('request');
    }

    public function test_an_advance_not_sent_in_time_ends_the_request_and_zero_turns_it_off(): void
    {
        $r = $this->accepted();
        $this->travel(CommissionDesk::DEPOSIT_DAYS + 1)->days();
        $this->assertSame(CommissionRequest::EXPIRED, $r->fresh()->currentStatus());
        $this->pay($r)->assertSessionHasErrors('request');
        $this->travelBack();

        // The team can change the share, or turn it off; the change is logged.
        $this->asTeam()->put('/admin/settings/money-rules', ['payout_minimum' => 1000, 'deposit_percent' => 60])->assertSessionHasErrors('deposit_percent');
        $this->asTeam()->put('/admin/settings/money-rules', ['payout_minimum' => 1000, 'deposit_percent' => 0])->assertSessionHasNoErrors();
        $this->assertSame(1000, \App\Services\PayoutDesk::minimum());
        $this->assertDatabaseHas('activity_log', ['event' => 'money-rules']);
        $this->actingAs($this->artist->user)->withSession(['auth.password_confirmed_at' => now()->unix()])->put('/admin/settings/money-rules', ['payout_minimum' => 100, 'deposit_percent' => 0])->assertRedirect();
        $this->assertSame(1000, \App\Services\PayoutDesk::minimum());

        CommissionRequest::query()->delete();
        $r = $this->accepted();
        $this->assertSame(CommissionRequest::MAKING, $r->status);
        $this->assertNull($r->deposit_amount);
    }
}
