<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Services\ArtistAgreement;
use App\Services\Shipping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Customer coupons on orders (step 5.3). */
class OrderCouponTest extends TestCase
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
        Shipping::forgetRates();
        Setting::set('order.cod_max_amount', 10000);
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::Admin->value);
        $this->buyer = User::factory()->create();
        $this->buyer->addresses()->create([
            'recipient_name' => 'Nila Rahman', 'phone' => '01712345678', 'division' => 'Dhaka', 'district' => 'Dhaka',
            'address_line' => 'House 12, Road 5', 'is_default' => true,
        ]);
        $this->artist = ArtistProfile::factory()->approved()->create();
        $this->artist->user->assignRole(Role::Artist->value);
        app(ArtistAgreement::class)->accept($this->artist->user, $this->artist, $this->artist->display_name, request());
        $art = Artwork::factory()->published()->create(['artist_profile_id' => $this->artist->id, 'weight_kg' => 0.5]);
        $this->variant = ArtworkVariant::factory()->create(['artwork_id' => $art->id, 'price' => 2000, 'stock' => 3, 'is_active' => true]);
    }

    private function coupon(array $attributes = []): Coupon
    {
        return Coupon::create($attributes + ['code' => 'NEW10', 'scope' => Coupon::SCOPE_ORDER, 'type' => Coupon::TYPE_PERCENT, 'value' => 10, 'is_active' => true]);
    }

    private function toCheckout(): void
    {
        $this->actingAs($this->buyer)->post('/cart/items', ['variant_id' => $this->variant->id])->assertSessionHasNoErrors();
    }

    private function place(float $expected)
    {
        return $this->actingAs($this->buyer)->post('/checkout', ['address_id' => $this->buyer->addresses()->value('id'), 'method' => 'cod', 'expected_total' => $expected]);
    }

    public function test_a_coupon_takes_money_off_the_artworks_and_the_artist_keeps_their_share(): void
    {
        $coupon = $this->coupon(['max_discount' => 150]);
        $this->toCheckout();
        $this->post('/checkout/coupon', ['code' => ' new10 '])->assertSessionHasNoErrors();
        // 10% of 2000 = 200, but at most 150; delivery (70) stays.
        $this->get('/checkout')->assertInertia(fn ($page) => $page->where('coupon.code', 'NEW10')->where('coupon.discount', 150)->where('cart.total', 1920));
        $this->place(2070)->assertSessionHasErrors('total'); // the old total is refused
        $this->place(1920)->assertSessionHasNoErrors();

        $order = Order::sole();
        $this->assertEquals(150, $order->discount_total);
        $this->assertEquals(1920, $order->grand_total);
        $this->assertSame($coupon->id, $order->coupon_id);
        $this->assertSame(1, $coupon->fresh()->used_count);
        $this->assertEquals(1920, $order->payments()->sole()->amount);
        $item = $order->items()->sole();
        $this->assertEquals(2000, $item->line_total);
        $this->assertEquals(2000 - (float) $item->commission_amount, (float) $item->artist_earning); // the artist's share is not cut
        $this->actingAs($this->buyer)->get("/orders/{$order->number}")->assertInertia(fn ($page) => $page->where('order.discount_total', 150)->where('order.coupon_code', 'NEW10'));

        // The session coupon is gone after the order.
        $this->toCheckout();
        $this->get('/checkout')->assertInertia(fn ($page) => $page->where('coupon', null));
    }

    public function test_coupons_that_cant_be_used_are_refused(): void
    {
        $this->toCheckout();
        $this->post('/checkout/coupon', ['code' => 'NOPE'])->assertSessionHasErrors('coupon');
        Coupon::create(['code' => 'ARTIST50', 'scope' => Coupon::SCOPE_REGISTRATION, 'type' => Coupon::TYPE_PERCENT, 'value' => 50, 'is_active' => true]);
        $this->post('/checkout/coupon', ['code' => 'ARTIST50'])->assertSessionHasErrors('coupon'); // registration coupons are not for orders
        $this->coupon(['code' => 'OFF', 'is_active' => false]);
        $this->post('/checkout/coupon', ['code' => 'OFF'])->assertSessionHasErrors('coupon');
        $this->coupon(['code' => 'OLD', 'ends_at' => now()->subDay()]);
        $this->post('/checkout/coupon', ['code' => 'OLD'])->assertSessionHasErrors('coupon');
        $this->coupon(['code' => 'BIG', 'min_amount' => 5000]);
        $this->post('/checkout/coupon', ['code' => 'BIG'])->assertSessionHasErrors('coupon');
        $this->coupon(['code' => 'NILA', 'user_id' => User::factory()->create()->id]);
        $this->post('/checkout/coupon', ['code' => 'NILA'])->assertSessionHasErrors('coupon');
        $this->coupon(['code' => 'GONE', 'usage_limit' => 1])->forceFill(['used_count' => 1])->save();
        $this->post('/checkout/coupon', ['code' => 'GONE'])->assertSessionHasErrors('coupon');
    }

    public function test_once_per_person_and_a_cancelled_order_gives_it_back(): void
    {
        $coupon = $this->coupon(['type' => Coupon::TYPE_FIXED, 'value' => 300, 'per_user_limit' => 1, 'usage_limit' => 5]);
        $this->toCheckout();
        $this->post('/checkout/coupon', ['code' => 'NEW10'])->assertSessionHasNoErrors();
        $this->place(1770)->assertSessionHasNoErrors();
        $order = Order::sole();

        $this->toCheckout();
        $this->post('/checkout/coupon', ['code' => 'NEW10'])->assertSessionHasErrors('coupon');

        // The buyer cancels: the coupon can be used again.
        $this->post("/orders/{$order->number}/cancel")->assertSessionHasNoErrors();
        $this->assertSame(0, $coupon->fresh()->used_count);
        $this->assertSame(0, $coupon->redemptions()->count());
        $this->post('/checkout/coupon', ['code' => 'NEW10'])->assertSessionHasNoErrors();
    }

    public function test_a_coupon_switched_off_after_applying_stops_the_order(): void
    {
        $coupon = $this->coupon();
        $this->toCheckout();
        $this->post('/checkout/coupon', ['code' => 'NEW10'])->assertSessionHasNoErrors();
        $coupon->update(['is_active' => false]);
        $this->place(1870)->assertSessionHasErrors('coupon');
        $this->assertSame(0, Order::count());
        // The page drops it and says why.
        $this->get('/checkout')->assertInertia(fn ($page) => $page->missing('coupon.discount')->has('coupon.error')->where('cart.total', 2070));
    }

    public function test_admins_make_order_coupons(): void
    {
        $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => now()->unix()]);
        $this->get('/admin/coupons?scope=order')->assertOk()->assertInertia(fn ($page) => $page->where('scope', 'order')->where('types', ['percent', 'fixed']));
        $this->post('/admin/coupons', ['scope' => 'order', 'code' => 'eid-25', 'type' => 'free'])->assertSessionHasErrors('type');
        $this->post('/admin/coupons', ['scope' => 'order', 'code' => 'eid-25', 'type' => 'percent', 'value' => 25, 'max_discount' => 1000, 'min_amount' => 3000, 'per_user_limit' => 1])
            ->assertSessionHasNoErrors();
        $coupon = Coupon::where('code', 'EID-25')->sole();
        $this->assertSame(Coupon::SCOPE_ORDER, $coupon->scope);
        $this->assertEquals(3000, $coupon->min_amount);
        $this->patch("/admin/coupons/{$coupon->id}/active")->assertSessionHasNoErrors();
        $this->assertFalse($coupon->fresh()->is_active);
    }
}
