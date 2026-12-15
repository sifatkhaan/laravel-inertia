<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\ArtistProfile;
use App\Models\ArtistTransaction;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Refund;
use App\Models\ReturnRequest;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use App\Notifications\ReturnUpdate;
use App\Services\ArtistAgreement;
use App\Services\Ledger;
use App\Services\Shipping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** Returns and refunds (step 4.3). */
class ReturnTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $buyer;

    private ArtistProfile $artist;

    private ArtworkVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('originals');
        Shipping::forgetRates();
        Setting::set('order.cod_max_amount', 10000);
        Setting::set('order.escrow_days', 7);
        Setting::set('order.return_window_days', 7);
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::Admin->value);
        $this->buyer = User::factory()->create();
        $this->buyer->addresses()->create([
            'recipient_name' => 'Rumi Akter', 'phone' => '01712345678', 'division' => 'Dhaka', 'district' => 'Dhaka',
            'address_line' => 'House 12, Road 5', 'is_default' => true,
        ]);
        $this->artist = ArtistProfile::factory()->approved()->create();
        $this->artist->user->assignRole(Role::Artist->value);
        app(ArtistAgreement::class)->accept($this->artist->user, $this->artist, $this->artist->display_name, request());
        $art = Artwork::factory()->published()->create(['artist_profile_id' => $this->artist->id, 'weight_kg' => 0.5]);
        $this->variant = ArtworkVariant::factory()->create(['artwork_id' => $art->id, 'price' => 2000, 'stock' => 1, 'is_active' => true]);
    }

    private function asAdmin(?User $user = null): static
    {
        return $this->actingAs($user ?? $this->admin)->withSession(['auth.password_confirmed_at' => now()->unix()]);
    }

    /** One piece (2000 + 70 delivery), paid by bKash or cash, taken to "picked up". */
    private function sentParcel(string $method = 'cod'): Shipment
    {
        $this->actingAs($this->buyer)->post('/cart/items', ['variant_id' => $this->variant->id])->assertSessionHasNoErrors();
        $this->post('/checkout', ['address_id' => $this->buyer->addresses()->value('id'), 'method' => $method, 'expected_total' => 2070]
            + ($method === 'cod' ? [] : ['transaction_id' => 'TRX12345AB', 'sender_number' => '01812345678']))->assertSessionHasNoErrors();
        $order = Order::latest('id')->first();
        $method === 'cod'
            ? $this->asAdmin()->post("/admin/orders/{$order->id}/confirm")->assertSessionHasNoErrors()
            : $this->asAdmin()->post("/admin/orders/{$order->id}/payment/verify", ['amount' => 2070])->assertSessionHasNoErrors();
        $shipment = $order->shipments()->sole();
        $this->actingAs($this->artist->user)->post("/artist/orders/{$shipment->id}/confirm")->assertSessionHasNoErrors();
        $this->post("/artist/orders/{$shipment->id}/pack", ['photos' => [UploadedFile::fake()->image('a.jpg', 800, 600)], 'declared_value' => 2000])->assertSessionHasNoErrors();
        $this->post("/artist/orders/{$shipment->id}/ship", ['courier' => 'pathao', 'tracking_number' => 'DP1234-5678'])->assertSessionHasNoErrors();

        return $shipment->fresh();
    }

    private function delivered(): Shipment
    {
        $shipment = $this->sentParcel();
        $this->asAdmin()->post("/admin/orders/{$shipment->order_id}/shipments/{$shipment->id}/delivered")->assertSessionHasNoErrors();

        return $shipment->fresh();
    }

    private function askToReturn(Shipment $shipment, array $overrides = [])
    {
        $item = $shipment->items()->sole();

        return $this->actingAs($this->buyer)->post("/orders/{$shipment->order->number}/items/{$item->id}/return", $overrides + [
            'reason' => 'damaged', 'details' => 'The glass is cracked across the corner.',
            'refund_to_type' => 'bkash', 'refund_to_number' => '01911223344',
            'photos' => [UploadedFile::fake()->image('crack.jpg', 800, 600)],
        ]);
    }

    private function summary(): array
    {
        return app(Ledger::class)->summary($this->artist);
    }

    public function test_a_buyer_returns_a_damaged_artwork_and_is_refunded(): void
    {
        $shipment = $this->delivered();
        $order = $shipment->order;
        $this->actingAs($this->buyer)->get("/orders/{$order->number}")->assertInertia(fn ($page) => $page->where('order.parcels.0.items.0.can_return', true));

        // Checks: photos, details, a real mobile number; someone else's order is not found.
        $this->askToReturn($shipment, ['photos' => []])->assertSessionHasErrors('photos');
        $this->askToReturn($shipment, ['details' => 'bad'])->assertSessionHasErrors('details');
        $this->askToReturn($shipment, ['refund_to_number' => '12345'])->assertSessionHasErrors('refund_to_number');
        $stranger = User::factory()->create();
        $item = $shipment->items()->sole();
        $this->actingAs($stranger)->post("/orders/{$order->number}/items/{$item->id}/return", [])->assertNotFound();

        $this->askToReturn($shipment)->assertSessionHasNoErrors();
        $return = ReturnRequest::sole();
        $this->assertSame('requested', $return->status->value);
        $this->assertCount(1, $return->getMedia('photos'));
        // The number is stored encrypted, not as plain text.
        $this->assertStringNotContainsString('01911223344', (string) \DB::table('returns')->value('refund_to_number'));
        Notification::assertSentTo($this->admin, ReturnUpdate::class, fn ($n) => $n->event === ReturnUpdate::REQUESTED);
        Notification::assertSentTo($this->artist->user, ReturnUpdate::class, fn ($n) => $n->event === ReturnUpdate::ARTIST_REQUESTED);
        $this->askToReturn($shipment)->assertSessionHasErrors('return'); // only once

        // The artist's share (2000 − 300 commission) is held, and stays held after the window while the return is open.
        $this->travel(8)->days();
        $this->assertEquals(0, $this->summary()['available']);
        $this->assertEquals(0, $this->summary()['refunds']);
        $this->actingAs($this->artist->user)->get("/artist/orders/{$shipment->id}")->assertOk()->assertDontSee('01911223344')
            ->assertInertia(fn ($page) => $page->where('parcel.items.0.return.status', 'requested'));

        // Only staff who manage orders, with a fresh password; the number stays masked on the page.
        $moderator = User::factory()->create();
        $moderator->assignRole(Role::Moderator->value);
        $this->asAdmin($moderator)->get('/admin/returns')->assertForbidden();
        $this->asAdmin()->get('/admin/returns')->assertOk()->assertDontSee('01911223344')
            ->assertInertia(fn ($page) => $page->where('counts.open', 1)->where('returns.data.0.to', 'bKash •••• 3344'));
        $this->post("/admin/returns/{$return->id}/number")->assertNotFound(); // not before it is accepted

        // Paid for it: 2000 artwork + 70 delivery. Delivery is kept, so up to 2000.
        $this->get('/admin/returns')->assertInertia(fn ($page) => $page->where('returns.data.0.quote.price', 2000)->where('returns.data.0.quote.delivery', 70)
            ->where('returns.data.0.quote.coupon', 0)->where('returns.data.0.quote.paid', 2070)->where('returns.data.0.quote.max', 2000));
        // With a packing charge (30) and insurance (100) on the parcel: each counted once, packing kept, insurance paid back.
        $shipment->update(['packaging_fee' => 30, 'insurance_fee' => 100]);
        $order->payments()->update(['amount' => 2200]);
        $this->get('/admin/returns')->assertInertia(fn ($page) => $page->where('returns.data.0.quote.packing', 30)->where('returns.data.0.quote.insurance', 100)
            ->where('returns.data.0.quote.paid', 2200)->where('returns.data.0.quote.max', 2100));
        $shipment->update(['packaging_fee' => 0, 'insurance_fee' => 0]);
        $order->payments()->update(['amount' => 2070]);
        $this->post("/admin/returns/{$return->id}/approve", ['amount' => 2001, 'needs_return' => true])->assertSessionHasErrors('amount');
        $this->post("/admin/returns/{$return->id}/approve", ['amount' => 2000, 'needs_return' => true, 'note' => 'Keep the box'])->assertSessionHasNoErrors();
        Notification::assertSentTo($this->buyer, ReturnUpdate::class, fn ($n) => $n->event === ReturnUpdate::APPROVED);
        $this->post("/admin/returns/{$return->id}/refund", ['reference' => 'RFD12345'])->assertSessionHasErrors('return'); // not back yet
        $this->post("/admin/returns/{$return->id}/received", ['restock' => true])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->variant->fresh()->stock);

        $this->post("/admin/returns/{$return->id}/number")->assertOk()->assertJson(['number' => '01911223344'])->assertHeader('Cache-Control', 'no-store, private');
        $this->assertTrue(Activity::where('event', 'refund-number-viewed')->where('causer_id', $this->admin->id)->exists());
        $this->post("/admin/returns/{$return->id}/refund", ['reference' => 'no way!'])->assertSessionHasErrors('reference');
        $this->post("/admin/returns/{$return->id}/refund", ['reference' => 'rfd12345'])->assertSessionHasNoErrors();

        $this->assertSame('refunded', $return->fresh()->status->value);
        $refund = Refund::sole();
        $this->assertSame('RFD12345', $refund->gateway_refund_id);
        $this->assertEquals(2000, (float) $refund->amount);
        $this->assertSame('partially_refunded', $order->fresh()->payment_status->value); // delivery is not refunded
        // Hold, its end, and the artist's share of the refund: nothing left for this sale.
        $this->assertSame(['returnhold', 'returnback', 'refund'], ArtistTransaction::where('reference_type', $return->getMorphClass())->orderBy('id')->pluck('entry_key')->map(fn ($k) => explode(':', $k)[0])->all());
        $this->assertEquals(0, $this->summary()['balance']);
        $this->assertEquals(1700, $this->summary()['refunds']);
        Notification::assertSentTo($this->buyer, ReturnUpdate::class, fn ($n) => $n->event === ReturnUpdate::REFUNDED);
        Notification::assertSentTo($this->artist->user, ReturnUpdate::class, fn ($n) => $n->event === ReturnUpdate::ARTIST_REFUNDED);
        $this->post("/admin/returns/{$return->id}/number")->assertNotFound(); // closed

        // Every email renders without the full number.
        foreach ([ReturnUpdate::REQUESTED, ReturnUpdate::ARTIST_REQUESTED, ReturnUpdate::APPROVED, ReturnUpdate::ARTIST_APPROVED, ReturnUpdate::REFUNDED, ReturnUpdate::ARTIST_REFUNDED] as $event) {
            $html = (string) (new ReturnUpdate($event, $return->fresh()))->toMail($this->buyer)->render();
            $this->assertStringNotContainsString('01911223344', $html);
        }
    }

    public function test_the_refund_is_worked_out_from_what_was_paid_and_a_too_high_amount_can_be_corrected(): void
    {
        // 2000 artwork, 10% coupon (200), 70 delivery: the customer paid 1870 by bKash.
        Coupon::create(['code' => 'NEW10', 'scope' => Coupon::SCOPE_ORDER, 'type' => Coupon::TYPE_PERCENT, 'value' => 10, 'is_active' => true]);
        $this->actingAs($this->buyer)->post('/cart/items', ['variant_id' => $this->variant->id])->assertSessionHasNoErrors();
        $this->post('/checkout/coupon', ['code' => 'NEW10'])->assertSessionHasNoErrors();
        $this->post('/checkout', ['address_id' => $this->buyer->addresses()->value('id'), 'method' => 'manual_bkash', 'expected_total' => 1870,
            'transaction_id' => 'TRX12345AB', 'sender_number' => '01812345678'])->assertSessionHasNoErrors();
        $order = Order::sole();
        $this->asAdmin()->post("/admin/orders/{$order->id}/payment/verify", ['amount' => 1870])->assertSessionHasNoErrors();
        $shipment = $order->shipments()->sole();
        $this->actingAs($this->artist->user)->post("/artist/orders/{$shipment->id}/confirm")->assertSessionHasNoErrors();
        $this->post("/artist/orders/{$shipment->id}/pack", ['photos' => [UploadedFile::fake()->image('a.jpg', 800, 600)], 'declared_value' => 2000])->assertSessionHasNoErrors();
        $this->post("/artist/orders/{$shipment->id}/ship", ['courier' => 'pathao', 'tracking_number' => 'DP1234-5678'])->assertSessionHasNoErrors();
        $this->asAdmin()->post("/admin/orders/{$order->id}/shipments/{$shipment->id}/delivered")->assertSessionHasNoErrors();
        $this->askToReturn($shipment->fresh())->assertSessionHasNoErrors();
        $return = ReturnRequest::sole();

        // The breakdown: the coupon comes off, delivery stays with the customer: 2000 − 200 = 1800.
        $this->asAdmin()->get('/admin/returns')->assertInertia(fn ($page) => $page
            ->where('returns.data.0.quote.order_total', 1870)->where('returns.data.0.quote.received', 1870)
            ->where('returns.data.0.quote.price', 2000)->where('returns.data.0.quote.coupon', 200)
            ->where('returns.data.0.quote.delivery', 70)->where('returns.data.0.quote.max', 1800));
        $this->post("/admin/returns/{$return->id}/approve", ['amount' => 1801, 'needs_return' => false])->assertSessionHasErrors('amount');
        $this->post("/admin/returns/{$return->id}/approve", ['amount' => 1800, 'needs_return' => false])->assertSessionHasNoErrors();

        // A return agreed before this check, at the full artwork price, is no longer stuck: the amount is corrected when sending.
        $return->update(['refund_amount' => 2000]);
        $this->post("/admin/returns/{$return->id}/refund", ['reference' => 'RFD12345'])->assertSessionHasErrors('amount');
        $this->post("/admin/returns/{$return->id}/refund", ['reference' => 'RFD12345', 'amount' => 1801])->assertSessionHasErrors('amount');
        $this->post("/admin/returns/{$return->id}/refund", ['reference' => 'RFD12345', 'amount' => 1800])->assertSessionHasNoErrors();

        $this->assertEquals(1800, (float) Refund::sole()->amount);
        $this->assertEquals(1800, (float) $return->fresh()->refund_amount);
        $this->assertSame('partially_refunded', $order->fresh()->payment_status->value); // the 70 delivery stays paid
        $this->assertTrue($order->statusHistory()->where('note', 'like', 'Refund amount changed%')->exists());
        // The artist gives back all they were credited (2000 − 300); we cover the coupon.
        $this->assertEquals(1700, $this->summary()['refunds']);
        $this->travel(8)->days();
        $this->assertEquals(0, $this->summary()['balance']);
    }

    public function test_a_turned_down_return_releases_the_artists_money(): void
    {
        $shipment = $this->delivered();
        $this->askToReturn($shipment)->assertSessionHasNoErrors();
        $return = ReturnRequest::sole();

        // Nobody handles a return on their own order.
        $this->buyer->assignRole(Role::Admin->value);
        $this->asAdmin($this->buyer)->post("/admin/returns/{$return->id}/reject", ['note' => 'Looks fine to me'])->assertSessionHasErrors('return');

        $this->asAdmin()->post("/admin/returns/{$return->id}/reject", ['note' => 'x'])->assertSessionHasErrors('note');
        $this->post("/admin/returns/{$return->id}/reject", ['note' => 'The crack is not in the photos'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $return->fresh()->status->value);
        Notification::assertSentTo($this->buyer, ReturnUpdate::class, fn ($n) => $n->event === ReturnUpdate::REJECTED);
        $this->post("/admin/returns/{$return->id}/approve", ['amount' => 100, 'needs_return' => false])->assertSessionHasErrors('return');

        $this->travel(8)->days();
        $this->assertEquals(1700, $this->summary()['available']);
        $this->assertEquals(0, $this->summary()['refunds']);
        $this->assertSame(0, Refund::count());
    }

    public function test_a_quick_refund_without_the_artwork_coming_back_leaves_nothing_held(): void
    {
        $shipment = $this->delivered();
        $this->askToReturn($shipment)->assertSessionHasNoErrors();
        $return = ReturnRequest::sole();
        $this->asAdmin()->post("/admin/returns/{$return->id}/approve", ['amount' => 1000, 'needs_return' => false])->assertSessionHasNoErrors();
        $this->assertSame('received', $return->fresh()->status->value);
        $this->post("/admin/returns/{$return->id}/refund", ['reference' => 'RFD-QUICK1'])->assertSessionHasNoErrors();

        // Half the sale refunded: the artist gives back 1000 less our 150 commission on it; the rest waits for its date.
        $this->assertEquals(850, $this->summary()['refunds']);
        $this->assertEquals(850, $this->summary()['balance']);
        $this->assertEquals(850, $this->summary()['held']);
        $this->travel(8)->days();
        $this->assertEquals(850, $this->summary()['available']);
        $this->assertEquals(0, $this->summary()['held']);
    }

    public function test_returns_close_with_the_window_and_need_a_paid_delivered_parcel(): void
    {
        $sent = $this->sentParcel();
        $this->askToReturn($sent)->assertSessionHasErrors('return'); // not delivered yet

        $this->asAdmin()->post("/admin/orders/{$sent->order_id}/shipments/{$sent->id}/delivered")->assertSessionHasNoErrors();
        $this->travel(8)->days();
        $this->askToReturn($sent->fresh())->assertSessionHasErrors('return');
        $this->assertSame(0, ReturnRequest::count());
    }

    public function test_a_paid_parcel_the_artist_declined_is_refunded_to_the_paying_number(): void
    {
        $this->actingAs($this->buyer)->post('/cart/items', ['variant_id' => $this->variant->id]);
        $this->post('/checkout', ['address_id' => $this->buyer->addresses()->value('id'), 'method' => 'manual_bkash', 'expected_total' => 2070,
            'transaction_id' => 'TRX12345AB', 'sender_number' => '01812345678'])->assertSessionHasNoErrors();
        $order = Order::latest('id')->first();
        $this->asAdmin()->post("/admin/orders/{$order->id}/payment/verify", ['amount' => 2070])->assertSessionHasNoErrors();
        $shipment = $order->shipments()->sole();
        $this->actingAs($this->artist->user)->post("/artist/orders/{$shipment->id}/decline", ['reason' => 'It was damaged in my studio'])->assertSessionHasNoErrors();

        $this->asAdmin()->get('/admin/returns?tab=cancelled')->assertOk()->assertDontSee('01812345678')
            ->assertInertia(fn ($page) => $page->where('counts.cancelled', 1)->where('cancelledParcels.data.0.total', 2070)->where('cancelledParcels.data.0.to', 'bKash •••• 5678'));
        $this->post("/admin/returns/parcels/{$shipment->id}/number")->assertOk()->assertJson(['number' => '01812345678']);
        $this->post("/admin/returns/parcels/{$shipment->id}/refund", ['amount' => 2071, 'reference' => 'RFD999'])->assertSessionHasErrors('amount');
        $this->post("/admin/returns/parcels/{$shipment->id}/refund", ['amount' => 2070, 'reference' => 'RFD999'])->assertSessionHasNoErrors();
        $this->post("/admin/returns/parcels/{$shipment->id}/refund", ['amount' => 2070, 'reference' => 'RFD998'])->assertSessionHasErrors('refund');

        $this->assertSame('refunded', $order->fresh()->payment_status->value);
        $this->assertSame(0, ArtistTransaction::count());
        Notification::assertSentTo($this->buyer, ReturnUpdate::class, fn ($n) => $n->event === ReturnUpdate::CANCELLED_REFUNDED);
        $html = (string) (new ReturnUpdate(ReturnUpdate::CANCELLED_REFUNDED, Refund::sole()))->toMail($this->buyer)->render();
        $this->assertStringNotContainsString('01812345678', $html);
        $this->assertStringContainsString('5678', $html);
    }
}
