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
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** Orders in the admin panel: checking payments, confirming and cancelling (step 3.4). */
class AdminOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $buyer;

    private ArtworkVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();
        Shipping::forgetRates();
        Setting::set('order.cod_max_amount', 10000);
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::Admin->value);
        $this->buyer = User::factory()->create();
        $this->buyer->addresses()->create([
            'recipient_name' => 'Rumi Akter', 'phone' => '01712345678', 'division' => 'Dhaka', 'district' => 'Dhaka',
            'address_line' => 'House 12', 'is_default' => true,
        ]);
        $art = Artwork::factory()->published()->create(['artist_profile_id' => ArtistProfile::factory()->approved()->create()->id, 'weight_kg' => 0.5]);
        $this->variant = ArtworkVariant::factory()->create(['artwork_id' => $art->id, 'price' => 2000, 'stock' => 1, 'is_active' => true]);
    }

    /** The buyer orders the one piece (2000 + 70 delivery). */
    private function order(string $method = 'manual_bkash'): Order
    {
        $this->actingAs($this->buyer)->post('/cart/items', ['variant_id' => $this->variant->id])->assertSessionHasNoErrors();
        $this->post('/checkout', [
            'address_id' => $this->buyer->addresses()->value('id'), 'method' => $method, 'expected_total' => 2070,
        ] + ($method === 'cod' ? [] : ['transaction_id' => 'TRX12345AB', 'sender_number' => '01812345678']))->assertSessionHasNoErrors();
        $this->assertSame(0, $this->variant->fresh()->stock);

        return Order::latest('id')->first();
    }

    private function asAdmin(?User $user = null): static
    {
        return $this->actingAs($user ?? $this->admin)->withSession(['auth.password_confirmed_at' => time()]);
    }

    public function test_only_staff_with_the_right_to_manage_orders_see_them(): void
    {
        $order = $this->order();
        $this->actingAs($this->admin)->get('/admin/orders')->assertRedirect(route('password.confirm'));

        $moderator = User::factory()->create();
        $moderator->assignRole(Role::Moderator->value);
        $this->asAdmin($moderator)->get('/admin/orders')->assertForbidden();
        $this->asAdmin($moderator)->post("/admin/orders/{$order->id}/payment/verify", ['amount' => 2070])->assertForbidden();

        $this->asAdmin()->get('/admin/orders')->assertOk()
            ->assertInertia(fn ($page) => $page->where('counts.to_check', 1)->where('orders.data.0.transaction_id', 'TRX12345AB'));
        $this->get('/admin/orders?q=TRX123')->assertInertia(fn ($page) => $page->has('orders.data', 1));
        $this->get('/admin/orders?q=%25')->assertInertia(fn ($page) => $page->has('orders.data', 0));
        $this->get("/admin/orders/{$order->id}")->assertOk()
            ->assertInertia(fn ($page) => $page->where('order.number', $order->number)->where('canVerify', true)->where('ownOrder', false));
    }

    public function test_a_payment_is_marked_received_only_with_the_exact_amount(): void
    {
        $order = $this->order();

        $this->asAdmin()->post("/admin/orders/{$order->id}/payment/verify", ['amount' => 2000])->assertSessionHasErrors('amount');
        $this->assertSame('pending', $order->fresh()->status->value);

        $this->post("/admin/orders/{$order->id}/payment/verify", ['amount' => '2070.00'])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame('processing', $order->status->value);
        $this->assertSame('paid', $order->payment_status->value);
        $payment = $order->payments()->sole();
        $this->assertSame('success', $payment->status->value);
        $this->assertSame($this->admin->id, $payment->verified_by);
        $this->assertNotNull($payment->paid_at);
        $this->assertTrue($order->statusHistory()->where('to_status', 'processing')->where('changed_by', $this->admin->id)->exists());
        $this->assertTrue(Activity::where('subject_type', \App\Models\Payment::class)->where('causer_id', $this->admin->id)->exists());

        // Twice is refused, and a paid order can't simply be cancelled.
        $this->post("/admin/orders/{$order->id}/payment/verify", ['amount' => 2070])->assertSessionHasErrors('order');
        $this->post("/admin/orders/{$order->id}/payment/reject", ['reason' => 'Changed my mind'])->assertSessionHasErrors('order');
        $this->post("/admin/orders/{$order->id}/cancel", ['reason' => 'Changed my mind'])->assertSessionHasErrors('order');
        $this->assertSame('processing', $order->fresh()->status->value);
    }

    public function test_a_payment_not_found_cancels_the_order_and_puts_the_piece_back_on_sale(): void
    {
        $order = $this->order();
        $this->asAdmin()->post("/admin/orders/{$order->id}/payment/reject", ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->post("/admin/orders/{$order->id}/payment/reject", ['reason' => 'No such Transaction ID in the statement'])->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertSame('cancelled', $order->status->value);
        $this->assertSame('failed', $order->payments()->sole()->status->value);
        $this->assertSame('cancelled', $order->shipments()->sole()->status->value);
        $this->assertSame(1, $this->variant->fresh()->stock);
        $this->assertSame(0, $this->variant->fresh()->editions_sold);
    }

    public function test_cash_on_delivery_orders_are_confirmed_or_cancelled(): void
    {
        $order = $this->order('cod');
        // A bKash check doesn't apply to cash on delivery.
        $this->asAdmin()->post("/admin/orders/{$order->id}/payment/verify", ['amount' => 2070])->assertSessionHasErrors('order');

        $this->post("/admin/orders/{$order->id}/confirm", ['note' => 'Called, all good'])->assertSessionHasNoErrors();
        $this->assertSame('processing', $order->fresh()->status->value);
        $this->assertSame('cod_pending', $order->fresh()->payment_status->value);
        $this->post("/admin/orders/{$order->id}/confirm")->assertSessionHasErrors('order');

        $this->post("/admin/orders/{$order->id}/cancel", ['reason' => 'Customer did not answer'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $order->fresh()->status->value);
        $this->assertSame('cancelled', $order->payments()->sole()->status->value);
        $this->assertSame(1, $this->variant->fresh()->stock);
        $this->post("/admin/orders/{$order->id}/cancel", ['reason' => 'Again please'])->assertSessionHasErrors('order');
        $this->assertSame(1, $this->variant->fresh()->stock, 'stock is put back only once');
    }

    public function test_nobody_handles_their_own_order(): void
    {
        $this->buyer->assignRole(Role::Admin->value);
        $order = $this->order();

        $this->asAdmin($this->buyer)->get("/admin/orders/{$order->id}")->assertInertia(fn ($page) => $page->where('ownOrder', true));
        $this->post("/admin/orders/{$order->id}/payment/verify", ['amount' => 2070])->assertSessionHasErrors('order');
        $this->post("/admin/orders/{$order->id}/cancel", ['reason' => 'Cancel my own'])->assertSessionHasErrors('order');
        $this->assertSame('pending', $order->fresh()->status->value);
    }
}
