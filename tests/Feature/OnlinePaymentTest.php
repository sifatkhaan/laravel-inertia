<?php

namespace Tests\Feature;

use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\CommissionRequest;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use App\Notifications\NewOrderForStaff;
use App\Notifications\OnlinePaymentForStaff;
use App\Notifications\OrderUpdate;
use App\Notifications\ParcelForArtist;
use App\Services\OnlinePayments;
use App\Services\ReturnDesk;
use App\Services\Shipping;
use App\Services\SslCommerz;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Paying online with SSLCommerz (step 6.2). Their server is played by $bank; nothing leaves this machine. */
class OnlinePaymentTest extends TestCase
{
    use RefreshDatabase;

    private const PAGE = 'https://sandbox.sslcommerz.com/EasyCheckOut/testcde123';

    private User $buyer;

    private User $admin;

    private ArtistProfile $artist;

    /** What "SSLCommerz" knows: transaction number => its facts. */
    private array $bank = [];

    private bool $down = false;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Shipping::forgetRates();
        Setting::set('order.cod_max_amount', 100000);
        config(['services.sslcommerz' => ['store_id' => 'teststore', 'store_password' => 'topsecret@ssl', 'sandbox' => true]]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::Admin->value);
        $this->buyer = User::factory()->create();
        $this->buyer->addresses()->create(['recipient_name' => 'Rumi Akter', 'phone' => '01712345678', 'division' => 'Dhaka', 'district' => 'Dhaka',
            'address_line' => 'House 12, Road 7', 'is_default' => true]);
        $this->artist = ArtistProfile::factory()->approved()->create();

        Http::preventStrayRequests();
        Http::fake(function ($request) {
            if ($this->down) {
                return Http::response('Bad gateway', 502);
            }
            $data = $request->data();
            if (str_contains($request->url(), 'gwprocess')) {
                return Http::response(['status' => 'SUCCESS', 'sessionkey' => 'k', 'GatewayPageURL' => self::PAGE]);
            }
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $q);
            if (str_contains($request->url(), 'validationserverAPI')) {
                $row = collect($this->bank)->firstWhere('val_id', $q['val_id']);

                return Http::response($row ?? ['status' => 'INVALID_TRANSACTION']);
            }
            $row = $this->bank[$q['tran_id']] ?? ['status' => 'FAILED', 'tran_id' => $q['tran_id'], 'val_id' => ''];

            return Http::response(['APIConnect' => 'DONE'] + $row);
        });
    }

    private function variant(int $price = 2000): ArtworkVariant
    {
        $art = Artwork::factory()->published()->create(['artist_profile_id' => $this->artist->id, 'weight_kg' => 0.5]);

        return ArtworkVariant::factory()->create(['artwork_id' => $art->id, 'price' => $price, 'stock' => 1, 'is_active' => true]);
    }

    private function checkout(ArtworkVariant $variant, string $method = OnlinePayments::METHOD)
    {
        $this->actingAs($this->buyer)->post('/cart/items', ['variant_id' => $variant->id])->assertSessionHasNoErrors();
        $page = $this->get('/checkout')->viewData('page')['props'];

        return $this->withHeaders(['X-Inertia' => 'true'])->post('/checkout', [
            'address_id' => $this->buyer->addresses()->value('id'), 'method' => $method, 'expected_total' => $page['cart']['total']]);
    }

    private function order(?ArtworkVariant $variant = null): Order
    {
        $this->checkout($variant ?? $this->variant())->assertStatus(409)->assertHeader('X-Inertia-Location', self::PAGE);
        $this->flushHeaders();

        return Order::latest('id')->first();
    }

    private function attempt(Order $order): Payment
    {
        return $order->payments()->where('gateway', OnlinePayments::METHOD)->latest('id')->firstOrFail();
    }

    private function bankPaid(Payment $p, array $more = []): void
    {
        $this->bank[$p->transaction_id] = $more + ['status' => 'VALID', 'tran_id' => $p->transaction_id, 'val_id' => 'V' . $p->id,
            'amount' => number_format((float) $p->amount, 2, '.', ''), 'store_amount' => '2018.25', 'currency_type' => 'BDT', 'currency' => 'BDT',
            'bank_tran_id' => 'BANK' . $p->id, 'card_type' => 'VISA-Dutch Bangla', 'card_no' => '411111XXXXXX1111', 'risk_level' => '0'];
    }

    private function back(Payment $p, string $result = 'success', array $more = [])
    {
        return $this->post("/payments/sslcommerz/{$result}", ['tran_id' => $p->transaction_id] + $more);
    }

    private function team()
    {
        return $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => now()->unix()]);
    }

    public function test_an_online_order_goes_ahead_once_the_money_is_confirmed(): void
    {
        $variant = $this->variant();
        $order = $this->order($variant);
        $payment = $this->attempt($order);
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame(OrderPaymentStatus::Unpaid, $order->payment_status);
        $this->assertSame(0, (int) $variant->fresh()->stock);
        $this->assertEquals(2070, $payment->amount);
        // Nobody is told about an order that isn't paid.
        Notification::assertNothingSent();
        Http::assertSent(fn ($r) => str_contains($r->url(), 'gwprocess') && $r['total_amount'] === '2070.00' && $r['currency'] === 'BDT'
            && strlen($r['tran_id']) <= 30 && !isset($r['ipn_url']));

        $this->bankPaid($payment);
        $this->back($payment)->assertStatus(303)->assertRedirect("/orders/{$order->number}");
        $order->refresh();
        $this->assertSame(OrderStatus::Processing, $order->status);
        $this->assertSame(OrderPaymentStatus::Paid, $order->payment_status);
        $this->assertSame(PaymentStatus::Success, $payment->fresh()->status);
        $this->assertNotNull($payment->fresh()->paid_at);
        $this->assertStringNotContainsString('411111', json_encode($payment->fresh()->gateway_payload));
        Notification::assertSentToTimes($this->buyer, OrderUpdate::class, 1);
        Notification::assertSentTo($this->artist->user, ParcelForArtist::class);
        Notification::assertSentTo($this->admin, NewOrderForStaff::class);

        // Their message and a second return change nothing more.
        $this->post('/payments/sslcommerz/message', ['tran_id' => $payment->transaction_id])->assertOk();
        $this->back($payment, 'fail');
        $this->assertSame(1, $order->payments()->count());
        $this->assertSame(PaymentStatus::Success, $payment->fresh()->status);
        Notification::assertSentToTimes($this->buyer, OrderUpdate::class, 1);
        $this->actingAs($this->buyer)->get("/orders/{$order->number}")->assertOk()->assertInertia(fn ($p) => $p->where('online.can_pay', false)->where('canCancel', false));
        $this->get("/orders/{$order->number}/invoice")->assertOk();
    }

    public function test_a_made_up_success_message_is_worth_nothing(): void
    {
        $order = $this->order();
        $payment = $this->attempt($order);
        $lie = ['status' => 'VALID', 'val_id' => 'V999', 'amount' => '2070.00', 'currency_type' => 'BDT', 'risk_level' => '0', 'verify_sign' => 'x'];
        $this->back($payment, 'success', $lie)->assertStatus(303);
        $this->post('/payments/sslcommerz/message', $lie + ['tran_id' => $payment->transaction_id])->assertOk();
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
        $this->assertSame(PaymentStatus::Initiated, $payment->fresh()->status);

        // A real payment made for something else does not count for this order.
        $this->bank['BBOTHER'] = ['status' => 'VALID', 'tran_id' => 'BBOTHER', 'val_id' => 'V1', 'amount' => '2070.00', 'currency_type' => 'BDT'];
        $this->back($payment, 'success', ['val_id' => 'V1']);
        $this->bank[$payment->transaction_id] = ['status' => 'VALID', 'tran_id' => 'BBOTHER', 'val_id' => 'V1', 'amount' => '2070.00', 'currency_type' => 'BDT'];
        $this->back($payment);
        $this->assertSame(OrderPaymentStatus::Unpaid, $order->fresh()->payment_status);

        // Unknown or malformed numbers: same answer, nothing asked, no error.
        foreach (['BB' . str_repeat('A', 24), "' OR 1=1", ['x']] as $id) {
            $this->post('/payments/sslcommerz/message', ['tran_id' => $id])->assertOk()->assertSee('OK');
            $this->post('/payments/sslcommerz/success', ['tran_id' => $id])->assertRedirect('/orders');
        }
        // These routes never start a session, which would sign the customer out.
        $this->assertSame([], $this->back($payment)->headers->getCookies());
    }

    public function test_a_wrong_amount_or_currency_is_held_and_never_opens_the_order(): void
    {
        foreach ([['amount' => '20.70'], ['currency_type' => 'USD']] as $wrong) {
            $order = $this->order();
            $payment = $this->attempt($order);
            $this->bankPaid($payment, $wrong);
            $this->back($payment);
            $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
            $this->assertSame(PaymentStatus::Review, $payment->fresh()->status);
            $this->assertSame(OnlinePayments::AMOUNT, $payment->fresh()->gateway_payload['issue']);
        }
        Notification::assertSentTo($this->admin, OnlinePaymentForStaff::class);
        Notification::assertNotSentTo($this->artist->user, ParcelForArtist::class);
        // Held money keeps the order from being cancelled under it, by the timer, the customer or the team.
        $this->travel(2)->hours();
        $this->artisan('payments:check')->assertSuccessful();
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
        $this->actingAs($this->buyer)->post("/orders/{$order->number}/cancel")->assertSessionHasErrors('order');
        $this->team()->post("/admin/orders/{$order->id}/cancel", ['reason' => 'No longer wanted'])->assertSessionHasErrors('order');
        $this->team()->post("/admin/orders/{$order->id}/payment/held/accept")->assertSessionHasErrors('order');
        $this->team()->post("/admin/orders/{$order->id}/payment/held/sent-back", ['payment' => $payment->id, 'reference' => 'RF-12345'])->assertSessionHasNoErrors();
        $this->assertSame(PaymentStatus::Refunded, $payment->fresh()->status);
        $this->assertEquals(0, ReturnDesk::paidIn($order));
    }

    public function test_the_customer_can_try_again_and_paying_twice_goes_to_the_team(): void
    {
        $order = $this->order();
        $first = $this->attempt($order);
        // Pressing "pay" again soon gives the same page, not a second payment.
        $this->actingAs($this->buyer)->withHeaders(['X-Inertia' => 'true'])->post("/orders/{$order->number}/pay")->assertStatus(409);
        $this->flushHeaders();
        $this->assertSame(1, $order->payments()->count());

        $this->back($first, 'cancel')->assertRedirect("/orders/{$order->number}");
        $this->assertSame(PaymentStatus::Cancelled, $first->fresh()->status);
        $this->actingAs($this->buyer)->get("/orders/{$order->number}")->assertInertia(fn ($p) => $p->where('online.can_pay', true)->where('online.tried', true));
        $this->withHeaders(['X-Inertia' => 'true'])->post("/orders/{$order->number}/pay")->assertStatus(409);
        $this->flushHeaders();
        $second = $this->attempt($order);
        $this->assertNotSame($first->id, $second->id);
        $this->bankPaid($second);
        $this->back($second);
        $this->assertSame(OrderPaymentStatus::Paid, $order->fresh()->payment_status);

        // The first page was still open in another tab and is paid too: found, kept apart, not counted as income.
        $this->bankPaid($first);
        $this->artisan('payments:check', ['--late' => true])->assertSuccessful();
        $this->assertSame(OnlinePayments::TWICE, $first->fresh()->gateway_payload['issue']);
        $this->assertEquals(2070, ReturnDesk::paidIn($order));
        $this->assertSame(1, Order::paymentToCheck()->count());
        $this->team()->get('/admin/orders?tab=to_check')->assertInertia(fn ($p) => $p->has('orders.data', 1));
        $this->team()->get("/admin/orders/{$order->id}")->assertOk();

        // Someone else can neither see nor pay the order.
        $this->actingAs(User::factory()->create())->post("/orders/{$order->number}/pay")->assertNotFound();
    }

    public function test_an_order_not_paid_in_time_is_cancelled_only_when_the_gateway_is_sure(): void
    {
        $variant = $this->variant();
        $order = $this->order($variant);
        $payment = $this->attempt($order);
        $this->travel(20)->minutes();
        $this->artisan('payments:check');
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);

        $this->travel(30)->minutes();
        $this->down = true;
        $this->artisan('payments:check')->assertSuccessful();
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
        $this->actingAs($this->buyer)->post("/orders/{$order->number}/cancel")->assertSessionHasErrors('order');
        $this->post('/payments/sslcommerz/message', ['tran_id' => $payment->transaction_id])->assertStatus(503);

        $this->down = false;
        $this->bank[$payment->transaction_id] = ['status' => 'PENDING', 'tran_id' => $payment->transaction_id];
        $this->artisan('payments:check');
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);

        $this->bank = [];
        $this->artisan('payments:check');
        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame(1, (int) $variant->fresh()->stock);
        Notification::assertSentTo($this->buyer, OrderUpdate::class, fn ($n) => $n->event === OrderUpdate::UNPAID);
        $this->actingAs($this->buyer)->get("/orders/{$order->number}")->assertOk();

        // The money comes after all: the order stays cancelled and its parcel is on the refund list, in full.
        $this->bankPaid($payment);
        $this->artisan('payments:check', ['--late' => true]);
        $order->refresh();
        $this->assertSame(OrderStatus::Cancelled, $order->status);
        $this->assertSame(OrderPaymentStatus::Paid, $order->payment_status);
        $this->assertSame(1, ReturnDesk::cancelledToRefund()->count());
        $this->assertEquals(2070, ReturnDesk::parcelTotal(Shipment::where('order_id', $order->id)->first()));
        Notification::assertSentTo($this->buyer, OrderUpdate::class, fn ($n) => $n->event === OrderUpdate::PAID_LATE);
        $this->team()->get('/admin/returns?tab=cancelled')->assertInertia(fn ($p) => $p->where('cancelledParcels.data.0.bank_id', 'BANK' . $payment->id));
    }

    public function test_a_payment_whose_customer_never_came_back_is_found(): void
    {
        $order = $this->order();
        $this->bankPaid($this->attempt($order));
        $this->travel(5)->minutes();
        $this->artisan('payments:check')->assertSuccessful();
        $this->assertSame(OrderStatus::Processing, $order->fresh()->status);
    }

    public function test_a_risky_payment_waits_for_the_team(): void
    {
        foreach (['accept', 'refuse'] as $choice) {
            $order = $this->order();
            $payment = $this->attempt($order);
            $this->bankPaid($payment, ['risk_level' => '1']);
            $this->back($payment);
            $this->assertSame(PaymentStatus::Review, $payment->fresh()->status);
            $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
            $this->actingAs($this->buyer)->get("/orders/{$order->number}")->assertInertia(fn ($p) => $p->where('online.held', true)->where('online.can_pay', false));
            $this->withSession(['auth.password_confirmed_at' => now()->unix()])->post("/admin/orders/{$order->id}/payment/held/accept");
            $this->assertSame(PaymentStatus::Review, $payment->fresh()->status);

            $this->team()->post("/admin/orders/{$order->id}/payment/held/{$choice}", ['reason' => 'The name does not match'])->assertSessionHasNoErrors();
            $order->refresh();
            $this->assertSame(OrderPaymentStatus::Paid, $order->payment_status);
            $this->assertSame($choice === 'accept' ? OrderStatus::Processing : OrderStatus::Cancelled, $order->status);
            $this->team()->post("/admin/orders/{$order->id}/payment/held/{$choice}", ['reason' => 'The name does not match'])->assertSessionHasErrors('order');
        }
        $this->assertSame(1, ReturnDesk::cancelledToRefund()->count());
    }

    public function test_when_the_gateway_is_down_the_order_is_kept_and_no_key_leaks(): void
    {
        $this->down = true;
        $this->checkout($this->variant())->assertRedirect()->assertSessionHasErrors('pay');
        $this->flushHeaders();
        $order = Order::sole();
        $this->assertSame(OrderStatus::Pending, $order->status);
        try {
            app(SslCommerz::class)->look('BB' . str_repeat('A', 24));
            $this->fail('Should not answer');
        } catch (\RuntimeException $e) {
            $this->assertStringNotContainsString('topsecret', $e->getMessage() . $e->getTraceAsString());
            $this->assertNull($e->getPrevious());
        }
        $this->down = false;
        $this->actingAs($this->buyer)->withHeaders(['X-Inertia' => 'true'])->post("/orders/{$order->number}/pay")->assertStatus(409);
        $this->flushHeaders();
        $page = $this->get("/orders/{$order->number}")->assertOk();
        $this->assertStringNotContainsString('topsecret', $page->getContent());
        // Cancelling an unpaid order puts the piece back.
        $this->post("/orders/{$order->number}/cancel")->assertSessionHasNoErrors();
        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
    }

    public function test_it_is_offered_only_when_safe_and_unpaid_orders_are_limited(): void
    {
        $this->assertTrue(SslCommerz::isTheirs(self::PAGE));
        foreach (['http://sandbox.sslcommerz.com/x', 'https://sslcommerz.com.evil.test/x', 'https://evilsslcommerz.com/x', 'javascript:alert(1)', ''] as $url) {
            $this->assertFalse(SslCommerz::isTheirs($url));
        }
        $this->order();
        $this->order();
        $third = $this->variant();
        $this->checkout($third)->assertSessionHasErrors('method');
        $this->flushHeaders();
        $this->assertSame(1, (int) $third->fresh()->stock);

        // Test keys on the live site would let a test card "buy" real art.
        $this->app['env'] = 'production';
        $this->assertFalse(SslCommerz::available());
        config(['services.sslcommerz.sandbox' => false]);
        $this->assertTrue(SslCommerz::available());
        $this->app['env'] = 'testing';
        config(['services.sslcommerz.store_id' => null]);
        $this->actingAs($this->buyer)->get('/checkout')->assertInertia(fn ($p) => $p->where('online', null));
        $this->assertFalse(OnlinePayments::offeredFor(500));
    }

    public function test_an_advance_returns_to_its_request_when_the_order_is_never_paid(): void
    {
        $variant = $this->variant(10000);
        $r = (new CommissionRequest)->forceFill(['user_id' => $this->buyer->id, 'artist_profile_id' => $this->artist->id, 'brief' => 'A pond at sunset', 'budget' => 10000,
            'status' => CommissionRequest::READY, 'quote_price' => 10000, 'artwork_id' => $variant->artwork_id, 'deposit_amount' => 1000, 'deposit_paid_at' => now()]);
        $r->save();
        $advance = $r->payments()->create(['gateway' => 'manual_bkash', 'transaction_id' => 'ADV12345678', 'amount' => 1000, 'status' => PaymentStatus::Success, 'paid_at' => now()]);

        $order = $this->order($variant);
        $this->assertEquals(1000, $order->deposit_total);
        $this->assertEquals((float) $order->grand_total - 1000, (float) $this->attempt($order)->amount);
        $this->travel(1)->hours();
        $this->artisan('payments:check');
        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertNull($r->fresh()->deposit_outcome);
        $this->assertTrue($advance->fresh()->payable->is($r));

        // Ordering again takes it off again, also when the customer cancels a cash-on-delivery order themselves.
        $this->checkout($variant, 'cod')->assertSessionHasNoErrors();
        $this->flushHeaders();
        $again = Order::latest('id')->first();
        $this->assertEquals(1000, $again->deposit_total);
        $this->actingAs($this->buyer)->post("/orders/{$again->number}/cancel")->assertSessionHasNoErrors();
        $this->assertNull($r->fresh()->deposit_outcome);
    }
}
