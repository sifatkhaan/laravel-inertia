<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\Order;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use App\Notifications\OrderUpdate;
use App\Services\ArtistAgreement;
use App\Services\Shipping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** Valuable artworks (step 3.8): delivery tier by price, insurance, no cash on delivery, condition photos and a handover code. */
class ValuableDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $buyer;

    private ArtistProfile $artist;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('originals');
        Notification::fake();
        Shipping::forgetRates();
        // Small limits so the test prices stay small: secured from ৳1,000, by hand from ৳5,000, 1% insurance.
        Setting::set('delivery.secured_min_amount', 1000);
        Setting::set('delivery.white_glove_min_amount', 5000);
        Setting::set('delivery.insurance_rate_percent', 1);
        Setting::set('order.cod_max_amount', 100000);
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::Admin->value);
        $this->buyer = User::factory()->create();
        $this->buyer->addresses()->create([
            'recipient_name' => 'Rumi Akter', 'phone' => '01712345678', 'division' => 'Dhaka', 'district' => 'Dhaka',
            'address_line' => 'House 12, Road 5', 'is_default' => true,
        ]);
        $this->artist = ArtistProfile::factory()->approved()->create();
        app(ArtistAgreement::class)->accept($this->artist->user, $this->artist, $this->artist->display_name, request());
    }

    private function asAdmin(): static
    {
        return $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()]);
    }

    private function photos(int $count): array
    {
        return array_map(fn ($i) => UploadedFile::fake()->image("p-$i.jpg", 800, 600), range(1, $count));
    }

    /** Puts an artwork of this price in the cart and returns what checkout shows. */
    private function cartFor(int $price): array
    {
        $art = Artwork::factory()->published()->create(['artist_profile_id' => $this->artist->id, 'weight_kg' => 0.5]);
        $variant = ArtworkVariant::factory()->create(['artwork_id' => $art->id, 'price' => $price, 'stock' => 1, 'is_active' => true]);
        $this->actingAs($this->buyer)->post('/cart/items', ['variant_id' => $variant->id])->assertSessionHasNoErrors();

        return $this->get('/checkout')->assertOk()->viewData('page')['props'];
    }

    private function placePaid(array $props): Order
    {
        $this->post('/checkout', [
            'address_id' => $this->buyer->addresses()->value('id'), 'method' => 'manual_bkash', 'expected_total' => $props['cart']['total'],
            'transaction_id' => 'TRX12345AB', 'sender_number' => '01812345678',
        ])->assertSessionHasNoErrors();
        $order = Order::latest('id')->first();
        $this->asAdmin()->post("/admin/orders/{$order->id}/payment/verify", ['amount' => $order->grand_total])->assertSessionHasNoErrors();

        return $order->fresh();
    }

    public function test_the_tier_follows_the_price_insurance_is_charged_and_cash_on_delivery_is_refused(): void
    {
        $props = $this->cartFor(2000);
        $this->assertSame('secured', $props['cart']['delivery']['parcels'][0]['tier']);
        $this->assertEquals(20, $props['cart']['insurance']);
        $this->assertEquals(2090, $props['cart']['total']); // 2000 + 70 delivery + 20 insurance
        $this->assertFalse($props['codAllowed']);
        $this->assertTrue($props['codValuable']);

        // Cash on delivery is refused even if someone posts it anyway.
        $this->post('/checkout', [
            'address_id' => $this->buyer->addresses()->value('id'), 'method' => 'cod', 'expected_total' => 2090,
        ])->assertSessionHasErrors('method');
        $this->assertSame(0, Order::count());

        $order = $this->placePaid($props);
        $this->assertEquals(20, $order->insurance_total);
        $this->assertEquals(2090, $order->grand_total);
        $parcel = $order->shipments()->sole();
        $this->assertSame('secured', $parcel->delivery_tier);
        $this->assertEquals(20, $parcel->insurance_fee);

        // A cheaper piece stays standard, with no insurance.
        $this->actingAs($this->buyer)->delete('/cart');
        Order::query()->update(['user_id' => $this->admin->id]);
        $cheap = Artwork::factory()->published()->create(['artist_profile_id' => $this->artist->id, 'weight_kg' => 0.5]);
        $v = ArtworkVariant::factory()->create(['artwork_id' => $cheap->id, 'price' => 900, 'stock' => 1, 'is_active' => true]);
        $this->post('/cart/items', ['variant_id' => $v->id]);
        $p = $this->get('/checkout')->viewData('page')['props'];
        $this->assertSame('standard', $p['cart']['delivery']['parcels'][0]['tier']);
        $this->assertEquals(0, $p['cart']['insurance']);
        $this->assertTrue($p['codAllowed']);
    }

    public function test_a_secured_parcel_needs_condition_photos_and_is_only_delivered_with_the_customers_code(): void
    {
        $order = $this->placePaid($this->cartFor(2000));
        $parcel = $order->shipments()->sole();
        $me = $this->artist->user;

        $this->actingAs($me)->post("/artist/orders/{$parcel->id}/confirm")->assertSessionHasNoErrors();
        // The artwork itself must be photographed before packing.
        $this->post("/artist/orders/{$parcel->id}/pack", ['photos' => $this->photos(1), 'declared_value' => 2000])->assertSessionHasErrors('condition_photos');
        $this->post("/artist/orders/{$parcel->id}/pack", ['photos' => $this->photos(1), 'condition_photos' => $this->photos(1), 'declared_value' => 2000])
            ->assertSessionHasErrors('condition_photos');
        $this->post("/artist/orders/{$parcel->id}/pack", ['photos' => $this->photos(1), 'condition_photos' => $this->photos(2), 'declared_value' => 2000])
            ->assertSessionHasNoErrors();
        $this->assertCount(2, $parcel->fresh()->getMedia('condition'));

        // Sent with a courier: the customer gets a code by email.
        $this->post("/artist/orders/{$parcel->id}/ship", ['courier' => 'pathao'])->assertSessionHasErrors('tracking_number');
        $this->post("/artist/orders/{$parcel->id}/ship", ['courier' => 'pathao', 'tracking_number' => 'DP123456'])->assertSessionHasNoErrors();
        $code = $parcel->fresh()->handover_code;
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        // Stored encrypted, never in plain text.
        $this->assertStringNotContainsString($code, (string) \DB::table('shipments')->where('id', $parcel->id)->value('handover_code'));
        Notification::assertSentTo($this->buyer, OrderUpdate::class, function (OrderUpdate $n) use ($code) {
            return str_contains((string) $n->toMail($this->buyer)->render(), $code);
        });

        // The customer sees the code on their order page; the shop team and the artist never do.
        $this->actingAs($this->buyer)->get("/orders/{$order->number}")->assertInertia(fn ($page) => $page->where('order.parcels.0.code', $code));
        $this->asAdmin()->get("/admin/orders/{$order->id}")->assertOk()->assertDontSee($code)
            ->assertInertia(fn ($page) => $page->where('order.shipments.0.code_waiting', true));
        $this->actingAs($me)->get("/artist/orders/{$parcel->id}")->assertOk()->assertDontSee($code);

        // No code, no delivery. Wrong codes count, and after five a new code is needed.
        $this->asAdmin()->post("/admin/orders/{$order->id}/shipments/{$parcel->id}/delivered")->assertSessionHasErrors('code');
        $wrong = $code === '111111' ? '222222' : '111111';
        foreach (range(1, 5) as $i) {
            $this->post("/admin/orders/{$order->id}/shipments/{$parcel->id}/delivered", ['code' => $wrong])->assertSessionHasErrors('code');
        }
        $this->post("/admin/orders/{$order->id}/shipments/{$parcel->id}/delivered", ['code' => $code])->assertSessionHasErrors('code');
        $this->assertSame('picked_up', $parcel->fresh()->status->value);

        $this->post("/admin/orders/{$order->id}/shipments/{$parcel->id}/code")->assertSessionHasNoErrors();
        $fresh = $parcel->fresh();
        $this->assertSame(0, $fresh->handover_attempts);
        $this->post("/admin/orders/{$order->id}/shipments/{$parcel->id}/delivered", ['code' => $fresh->handover_code])->assertSessionHasNoErrors();
        $fresh->refresh();
        $this->assertSame('delivered', $fresh->status->value);
        $this->assertNotNull($fresh->handover_verified_at);
        $this->assertNull($fresh->handover_code);

        // The insurance policy number, and the customer's "it arrived fine" (only once, and only theirs).
        $this->post("/admin/orders/{$order->id}/shipments/{$parcel->id}/insurance", ["insurance_reference" => "POL-2026/77"])->assertSessionHasNoErrors();
        $this->assertSame('POL-2026/77', $fresh->fresh()->insurance_reference);
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->post("/orders/{$order->number}/parcels/{$parcel->id}/received")->assertNotFound();
        $this->actingAs($this->buyer)->post("/orders/{$order->number}/parcels/{$parcel->id}/received")->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotNull($parcel->fresh()->customer_confirmed_at);
        $this->post("/orders/{$order->number}/parcels/{$parcel->id}/received")->assertSessionHasErrors('shipment');

        // The code never reaches the activity log.
        $this->assertFalse(Activity::where('subject_type', Shipment::class)->get()->contains(fn ($a) => str_contains(json_encode($a->properties), 'handover_code')));
    }

    public function test_a_very_valuable_piece_is_handed_over_in_person_against_the_code(): void
    {
        $order = $this->placePaid($this->cartFor(6000));
        $parcel = $order->shipments()->sole();
        $this->assertSame('white_glove', $parcel->delivery_tier);
        $me = $this->artist->user;
        $this->actingAs($me)->post("/artist/orders/{$parcel->id}/confirm");
        $this->post("/artist/orders/{$parcel->id}/pack", ['photos' => $this->photos(1), 'condition_photos' => $this->photos(3), 'declared_value' => 6000])
            ->assertSessionHasNoErrors();

        // Not with a courier, and only with an agreed time.
        $this->post("/artist/orders/{$parcel->id}/ship", ['courier' => 'pathao', 'tracking_number' => 'DP123456'])->assertSessionHasErrors('courier');
        $this->post("/artist/orders/{$parcel->id}/ship", ['courier' => 'artist'])->assertSessionHasErrors('handover_at');
        $at = now()->addDay()->setTime(16, 0);
        $this->post("/artist/orders/{$parcel->id}/ship", ['courier' => 'artist', 'handover_at' => $at->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        $parcel->refresh();
        $this->assertSame('picked_up', $parcel->status->value);
        $this->assertTrue($parcel->handover_at->equalTo($at));

        // Another artist can't hand it over; this artist needs the right code.
        $other = ArtistProfile::factory()->approved()->create();
        app(ArtistAgreement::class)->accept($other->user, $other, $other->display_name, request());
        $this->actingAs($other->user)->post("/artist/orders/{$parcel->id}/handover", ['code' => $parcel->handover_code])->assertNotFound();
        $this->actingAs($me)->post("/artist/orders/{$parcel->id}/handover", ['code' => '000000' === $parcel->handover_code ? '999999' : '000000'])
            ->assertSessionHasErrors('code');
        $this->post("/artist/orders/{$parcel->id}/handover", ['code' => $parcel->handover_code])->assertSessionHasNoErrors();
        $this->assertSame('delivered', $parcel->fresh()->status->value);
    }

    public function test_the_shop_team_sets_the_limits_and_they_must_make_sense(): void
    {
        $this->asAdmin()->put('/admin/settings/payments', ['secured_min_amount' => 80000, 'white_glove_min_amount' => 50000, 'insurance_rate_percent' => 1])
            ->assertSessionHasErrors('white_glove_min_amount');
        $this->put('/admin/settings/payments', ['secured_min_amount' => 60000, 'white_glove_min_amount' => 200000, 'insurance_rate_percent' => 1.5])
            ->assertSessionHasNoErrors();
        $this->assertEquals(60000, Setting::get('delivery.secured_min_amount'));
        $this->assertEquals(1.5, Setting::get('delivery.insurance_rate_percent'));
        $this->put('/admin/settings/payments', ['insurance_rate_percent' => 50])->assertSessionHasErrors('insurance_rate_percent');
    }
}
