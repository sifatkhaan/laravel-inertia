<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Services\Shipping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The customer's own orders: the list, the parcel steps, the invoice and cancelling (step 3.6). */
class CustomerOrdersTest extends TestCase
{
    use RefreshDatabase;

    private User $buyer;

    private ArtworkVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();
        Shipping::forgetRates();
        Setting::set('order.cod_max_amount', 10000);
        $this->buyer = User::factory()->create();
        $this->buyer->addresses()->create([
            'recipient_name' => 'Rumi Akter', 'phone' => '01712345678', 'division' => 'Dhaka', 'district' => 'Dhaka',
            'address_line' => 'House 12, Road 5', 'is_default' => true,
        ]);
        $art = Artwork::factory()->published()->create(['artist_profile_id' => ArtistProfile::factory()->approved()->create()->id, 'weight_kg' => 0.5]);
        $this->variant = ArtworkVariant::factory()->create(['artwork_id' => $art->id, 'price' => 2000, 'stock' => 1, 'is_active' => true]);
    }

    private function order(string $method = 'cod'): Order
    {
        $this->actingAs($this->buyer)->post('/cart/items', ['variant_id' => $this->variant->id])->assertSessionHasNoErrors();
        $this->post('/checkout', [
            'address_id' => $this->buyer->addresses()->value('id'), 'method' => $method, 'expected_total' => 2070,
        ] + ($method === 'cod' ? [] : ['transaction_id' => 'TRX12345AB', 'sender_number' => '01812345678']))->assertSessionHasNoErrors();

        return Order::latest('id')->first();
    }

    public function test_customers_see_only_their_own_orders_and_invoices(): void
    {
        $this->actingAs($this->buyer)->get('/orders')->assertOk()->assertInertia(fn ($page) => $page->component('Account/Orders')->has('orders.data', 0));
        $order = $this->order();

        $this->get('/orders')->assertInertia(fn ($page) => $page->has('orders.data', 1)
            ->where('orders.data.0.number', $order->number)->where('orders.data.0.parcels.0', 'pending'));
        $this->get("/orders/{$order->number}")->assertInertia(fn ($page) => $page->where('canCancel', true)
            ->where('order.parcels.0.steps.0.to', 'pending'));
        $this->get("/orders/{$order->number}/invoice")->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee($order->number)->assertSee('House 12, Road 5')->assertSee($this->buyer->email);

        $other = User::factory()->create();
        $this->actingAs($other)->get('/orders')->assertInertia(fn ($page) => $page->has('orders.data', 0));
        $this->get("/orders/{$order->number}")->assertNotFound();
        $this->get("/orders/{$order->number}/invoice")->assertNotFound();
        $this->post("/orders/{$order->number}/cancel")->assertNotFound();
        $this->assertSame('pending', $order->fresh()->status->value);

        auth()->logout();
        $this->get('/orders')->assertRedirect('/login');
        $this->get("/orders/{$order->number}/invoice")->assertRedirect('/login');
    }

    public function test_a_cash_on_delivery_order_can_be_cancelled_until_it_is_confirmed(): void
    {
        $order = $this->order();
        $this->assertSame(0, $this->variant->fresh()->stock);

        $this->post("/orders/{$order->number}/cancel")->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame('cancelled', $order->status->value);
        $this->assertSame('cancelled', $order->shipments()->sole()->status->value);
        $this->assertSame('cancelled', $order->payments()->sole()->status->value);
        $this->assertSame(1, $this->variant->fresh()->stock);

        // A second try changes nothing.
        $this->post("/orders/{$order->number}/cancel")->assertSessionHasErrors('order');
        $this->assertSame(1, $this->variant->fresh()->stock);
    }

    public function test_orders_that_went_ahead_or_were_paid_by_wallet_are_not_cancelled_by_the_customer(): void
    {
        $order = $this->order();
        $admin = User::factory()->create();
        $admin->assignRole(Role::Admin->value);
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
            ->post("/admin/orders/{$order->id}/confirm")->assertSessionHasNoErrors();

        $this->actingAs($this->buyer)->get("/orders/{$order->number}")->assertInertia(fn ($page) => $page->where('canCancel', false));
        $this->post("/orders/{$order->number}/cancel")->assertSessionHasErrors('order');
        $this->assertSame('processing', $order->fresh()->status->value);

        $art = Artwork::factory()->published()->create(['artist_profile_id' => ArtistProfile::factory()->approved()->create()->id, 'weight_kg' => 0.5]);
        $this->variant = ArtworkVariant::factory()->create(['artwork_id' => $art->id, 'price' => 2000, 'stock' => 1, 'is_active' => true]);
        $wallet = $this->order('manual_bkash');
        $this->get("/orders/{$wallet->number}")->assertInertia(fn ($page) => $page->where('canCancel', false));
        $this->post("/orders/{$wallet->number}/cancel")->assertSessionHasErrors('order');
        $this->assertSame('pending', $wallet->fresh()->status->value);
    }
}
