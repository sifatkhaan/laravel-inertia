<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Address;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Services\Checkout;
use App\Services\Shipping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** Checkout: cash on delivery and bKash/Nagad by hand (step 3.3). */
class CheckoutTest extends TestCase
{
    use RefreshDatabase;

    private User $buyer;

    private Address $address;

    protected function setUp(): void
    {
        parent::setUp();
        Shipping::forgetRates();
        Setting::set('order.cod_max_amount', 10000);
        Setting::set('order.gift_wrap_fee', 100);
        $this->buyer = User::factory()->create();
        $this->address = $this->buyer->addresses()->create([
            'recipient_name' => 'Rumi Akter', 'phone' => '01712345678', 'division' => 'Dhaka', 'district' => 'Dhaka',
            'address_line' => 'House 12, Road 7', 'is_default' => true,
        ]);
    }

    private function variant(int $price = 2000, int $stock = 1, array $artwork = [], ?ArtistProfile $artist = null): ArtworkVariant
    {
        $artist ??= ArtistProfile::factory()->approved()->create();
        $art = Artwork::factory()->published()->create($artwork + ['artist_profile_id' => $artist->id, 'weight_kg' => 0.5]);

        return ArtworkVariant::factory()->create(['artwork_id' => $art->id, 'price' => $price, 'stock' => $stock, 'is_active' => true]);
    }

    private function fill(ArtworkVariant ...$variants): void
    {
        foreach ($variants as $variant) {
            $this->actingAs($this->buyer)->post('/cart/items', ['variant_id' => $variant->id])->assertSessionHasNoErrors();
        }
    }

    private function place(array $input = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->buyer)->post('/checkout', $input + [
            'address_id' => $this->address->id, 'method' => 'cod', 'expected_total' => 0,
        ]);
    }

    public function test_checkout_needs_a_verified_account_and_something_in_the_cart(): void
    {
        $this->get('/checkout')->assertRedirect('/login');
        $this->actingAs(User::factory()->unverified()->create())->get('/checkout')->assertRedirect('/verify-email');
        $this->actingAs($this->buyer)->get('/checkout')->assertRedirect('/cart');

        $this->fill($this->variant());
        $this->get('/checkout')->assertOk()->assertInertia(fn ($page) => $page->component('Checkout')
            ->where('addressId', $this->address->id)->where('cart.total', 2070)->where('codAllowed', true)
            ->where('numbers.manual_bkash', ['number' => Checkout::DEMO_NUMBER, 'demo' => true]));
    }

    public function test_a_cash_on_delivery_order_is_split_by_artist_and_takes_the_stock(): void
    {
        $nila = ArtistProfile::factory()->approved()->create(['commission_rate' => 20]);
        $river = $this->variant(3000, 1, [], $nila);
        $print = $this->variant(1000, 5, ['is_fragile' => true], $nila);
        $other = $this->variant(2500);
        $this->fill($river, $print, $other);
        $this->patch('/cart/items/' . $this->buyer->fresh()->cart->items()->where('artwork_variant_id', $print->id)->value('id'), ['gift_wrap' => true]);

        // Nila's parcel: 1 kg, fragile → 70 + 150; the other artist's 0.5 kg → 70. Gift wrap 100.
        $total = 3000 + 1000 + 2500 + 100 + 220 + 70;
        $this->place(['expected_total' => $total, 'note' => 'Please call before coming.'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $order = Order::sole();
        $this->assertMatchesRegularExpression('/^ART-\d{4}-\d{5}$/', $order->number);
        $this->assertSame('cod_pending', $order->payment_status->value);
        $this->assertEquals($total, $order->grand_total);
        $this->assertEquals(290, $order->shipping_total);
        $this->assertSame('Rumi Akter', $order->shipping_address['recipient_name']);
        $this->assertSame(2, $order->shipments()->count());
        $this->assertEquals(150, $order->shipments()->where('artist_profile_id', $nila->id)->value('packaging_fee'));

        // Commission is frozen on each line: 20% for Nila.
        $line = $order->items()->where('artwork_variant_id', $river->id)->sole();
        $this->assertEquals(600, $line->commission_amount);
        $this->assertEquals(2400, $line->artist_earning);

        // Stock is taken, the cart is emptied, the change is logged, and the order page is the buyer's alone.
        $this->assertSame(0, $river->fresh()->stock);
        $this->assertSame(4, $print->fresh()->stock);
        $this->assertSame(0, $this->buyer->fresh()->cart->items()->count());
        $this->assertTrue(Activity::where('subject_type', Order::class)->where('subject_id', $order->id)->exists());
        $this->get("/orders/{$order->number}")->assertOk()->assertInertia(fn ($page) => $page->component('OrderPlaced')->has('order.parcels', 2));
        $this->actingAs(User::factory()->create())->get("/orders/{$order->number}")->assertNotFound();
    }

    public function test_bkash_by_hand_needs_a_transaction_id_and_the_sender_number(): void
    {
        $this->fill($this->variant(2000));
        $base = ['method' => 'manual_bkash', 'expected_total' => 2070];

        $this->place($base)->assertSessionHasErrors(['transaction_id', 'sender_number']);
        $this->place($base + ['transaction_id' => 'ab#12', 'sender_number' => '123'])->assertSessionHasErrors(['transaction_id', 'sender_number']);
        $this->assertSame(0, Order::count());

        $this->place($base + ['transaction_id' => ' 9bx4k2m7qa ', 'sender_number' => '+8801812345678'])->assertSessionHasNoErrors();
        $payment = Payment::sole();
        $this->assertSame('9BX4K2M7QA', $payment->transaction_id);
        $this->assertSame('01812345678', $payment->sender_number);
        $this->assertSame('initiated', $payment->status->value);
        $this->assertSame('unpaid', Order::sole()->payment_status->value);

        // The same Transaction ID can't pay twice.
        $this->fill($this->variant(2000));
        $this->place($base + ['transaction_id' => '9BX4K2M7QA', 'sender_number' => '01812345678'])->assertSessionHasErrors('transaction_id');
        $this->assertSame(1, Order::count());
    }

    public function test_nothing_is_ordered_when_the_total_stock_or_address_is_not_right(): void
    {
        $variant = $this->variant(2000);
        $this->fill($variant);

        // A total the customer didn't see (the price changed in between).
        $variant->update(['price' => 2500]);
        $this->place(['expected_total' => 2070])->assertSessionHasErrors('total');

        // Someone else's address.
        $stranger = User::factory()->create()->addresses()->create($this->address->only('recipient_name', 'phone', 'division', 'district', 'address_line'));
        $this->place(['address_id' => $stranger->id, 'expected_total' => 2570])->assertSessionHasErrors('address_id');

        // Sold to someone else in the meantime.
        $variant->update(['stock' => 0]);
        $this->place(['expected_total' => 2570])->assertSessionHasErrors('cart');

        // Over the cash-on-delivery limit.
        $variant->update(['stock' => 1, 'price' => 20000]);
        $this->place(['expected_total' => 20070])->assertSessionHasErrors('method');

        $this->assertSame(0, Order::count());
        $this->assertSame(1, $variant->fresh()->stock);

        // Unknown method or a made-up order number.
        $this->place(['method' => 'free', 'expected_total' => 20070])->assertSessionHasErrors('method');
        $this->get('/orders/ART-2612-99999')->assertNotFound();
    }

    public function test_a_second_tap_cannot_order_twice(): void
    {
        $this->fill($this->variant(2000));
        $this->place(['expected_total' => 2070])->assertSessionHasNoErrors();
        $this->place(['expected_total' => 2070])->assertSessionHasErrors('cart');
        $this->assertSame(1, Order::count());
    }

    public function test_admins_set_the_payment_numbers(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::Admin->value);
        $this->actingAs($admin)->get('/admin/settings/payments')->assertRedirect(route('password.confirm'));
        $this->actingAs($this->buyer)->withSession(['auth.password_confirmed_at' => time()])
            ->put('/admin/settings/payments', ['bkash_number' => '01711111111'])->assertRedirect();
        $this->assertNull(Setting::get('payment.manual_bkash_number'));

        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);
        $this->put('/admin/settings/payments', ['bkash_number' => '12345'])->assertSessionHasErrors('bkash_number');
        $this->put('/admin/settings/payments', ['bkash_number' => '+880 1711-111111', 'nagad_number' => '', 'cod_max_amount' => 5000])
            ->assertSessionHasNoErrors();

        $numbers = Checkout::paymentNumbers();
        $this->assertSame(['number' => '01711111111', 'demo' => false], $numbers['manual_bkash']);
        $this->assertTrue($numbers['manual_nagad']['demo']);
        $this->assertSame(5000.0, Checkout::codLimit());
    }
}
