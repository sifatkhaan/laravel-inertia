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
use App\Services\ArtistAgreement;
use App\Services\Shipping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** The artist confirms, packs (with photos) and sends a parcel; the shop team marks it delivered (step 3.5). */
class ArtistFulfilmentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $buyer;

    private ArtistProfile $artist;

    private ArtworkVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('originals');
        Shipping::forgetRates();
        Setting::set('order.cod_max_amount', 10000);
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::Admin->value);
        $this->buyer = User::factory()->create();
        $this->buyer->addresses()->create([
            'recipient_name' => 'Rumi Akter', 'phone' => '01712345678', 'division' => 'Dhaka', 'district' => 'Dhaka',
            'address_line' => 'House 12, Road 5', 'is_default' => true,
        ]);
        $this->artist = $this->approvedArtist();
        $art = Artwork::factory()->published()->create(['artist_profile_id' => $this->artist->id, 'weight_kg' => 0.5]);
        $this->variant = ArtworkVariant::factory()->create(['artwork_id' => $art->id, 'price' => 2000, 'stock' => 1, 'is_active' => true]);
    }

    private function approvedArtist(): ArtistProfile
    {
        $profile = ArtistProfile::factory()->approved()->create();
        app(ArtistAgreement::class)->accept($profile->user, $profile, $profile->display_name, request());

        return $profile;
    }

    private function order(string $method = 'cod'): Order
    {
        $this->actingAs($this->buyer)->post('/cart/items', ['variant_id' => $this->variant->id])->assertSessionHasNoErrors();
        $this->post('/checkout', [
            'address_id' => $this->buyer->addresses()->value('id'), 'method' => $method, 'expected_total' => 2070,
        ] + ($method === 'cod' ? [] : ['transaction_id' => 'TRX12345AB', 'sender_number' => '01812345678']))->assertSessionHasNoErrors();

        return Order::latest('id')->first();
    }

    private function asAdmin(): static
    {
        return $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()]);
    }

    /** A cash-on-delivery order the shop team has confirmed, so it is going ahead. */
    private function goingAhead(): Shipment
    {
        $order = $this->order();
        $this->asAdmin()->post("/admin/orders/{$order->id}/confirm")->assertSessionHasNoErrors();

        return $order->shipments()->sole();
    }

    private function photos(int $count = 2): array
    {
        return array_map(fn ($i) => UploadedFile::fake()->image("box-$i.jpg", 800, 600), range(1, $count));
    }

    public function test_artists_only_see_their_own_parcels_of_orders_that_are_going_ahead(): void
    {
        $order = $this->order();
        $shipment = $order->shipments()->sole();
        $me = $this->artist->user;

        // Not confirmed by the shop team yet: the artist doesn't see it.
        $this->actingAs($me)->get('/artist/orders')->assertOk()->assertInertia(fn ($page) => $page->where('counts.to_confirm', 0));
        $this->get("/artist/orders/{$shipment->id}")->assertNotFound();

        $this->asAdmin()->post("/admin/orders/{$order->id}/confirm")->assertSessionHasNoErrors();
        $this->actingAs($me)->get('/artist/orders')->assertInertia(fn ($page) => $page->where('counts.to_confirm', 1)->where('parcels.data.0.number', $order->number));
        // Before confirming, the artist sees the district but not the customer's name, phone or address.
        $this->get("/artist/orders/{$shipment->id}")->assertOk()
            ->assertInertia(fn ($page) => $page->where('parcel.address', null)->where('parcel.cod_amount', 2070)->where('suggestedCourier', 'pathao'));

        // Another artist gets nothing.
        $this->actingAs($this->approvedArtist()->user)->get("/artist/orders/{$shipment->id}")->assertNotFound();
        $this->post("/artist/orders/{$shipment->id}/confirm")->assertNotFound();
        $this->assertSame('pending', $shipment->fresh()->status->value);

        // A customer is sent away from the artist panel.
        $this->actingAs($this->buyer)->post("/artist/orders/{$shipment->id}/confirm")->assertRedirect();
        $this->assertSame('pending', $shipment->fresh()->status->value);
    }

    public function test_a_parcel_goes_from_confirm_to_delivered_and_cash_on_delivery_is_then_paid(): void
    {
        $shipment = $this->goingAhead();
        $me = $this->artist->user;
        $this->assertTrue($shipment->confirm_by->isFuture());

        // Steps can't be skipped.
        $this->actingAs($me)->post("/artist/orders/{$shipment->id}/pack", ['photos' => $this->photos(), 'declared_value' => 2000])->assertSessionHasErrors('shipment');

        $this->post("/artist/orders/{$shipment->id}/confirm")->assertSessionHasNoErrors();
        $this->assertSame('confirmed', $shipment->fresh()->status->value);
        $this->get("/artist/orders/{$shipment->id}")->assertInertia(fn ($page) => $page->where('parcel.address.phone', '01712345678'));

        // Packing needs photos, and only pictures.
        $this->post("/artist/orders/{$shipment->id}/pack", ['declared_value' => 2000])->assertSessionHasErrors('photos');
        $this->post("/artist/orders/{$shipment->id}/pack", ['photos' => [UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')], 'declared_value' => 2000])
            ->assertSessionHasErrors('photos.0');
        $this->post("/artist/orders/{$shipment->id}/pack", ['photos' => $this->photos(5), 'declared_value' => 2000])->assertSessionHasErrors('photos');
        $this->post("/artist/orders/{$shipment->id}/pack", ['photos' => $this->photos(), 'declared_value' => 2000])->assertSessionHasNoErrors();
        $shipment->refresh();
        $this->assertSame('packed', $shipment->status->value);
        $this->assertCount(2, $shipment->getMedia('packing'));
        $this->assertSame('originals', $shipment->getFirstMedia('packing')->disk);

        // The photos are only shown to this artist and the shop team.
        $media = $shipment->getFirstMedia('packing');
        $this->get("/artist/orders/{$shipment->id}/photos/{$media->id}")->assertOk();
        $this->actingAs($this->approvedArtist()->user)->get("/artist/orders/{$shipment->id}/photos/{$media->id}")->assertNotFound();
        $this->asAdmin()->get("/admin/orders/{$shipment->order_id}/shipments/{$shipment->id}/photos/{$media->id}")->assertOk();

        $this->actingAs($me)->post("/artist/orders/{$shipment->id}/ship", ['courier' => 'dhl', 'tracking_number' => 'ABC12345'])->assertSessionHasErrors('courier');
        $this->post("/artist/orders/{$shipment->id}/ship", ['courier' => 'pathao', 'tracking_number' => '<b>x'])->assertSessionHasErrors('tracking_number');
        $this->post("/artist/orders/{$shipment->id}/ship", ['courier' => 'pathao', 'tracking_number' => 'dp1234-5678'])->assertSessionHasNoErrors();
        $shipment->refresh();
        $this->assertSame('picked_up', $shipment->status->value);
        $this->assertSame('DP1234-5678', $shipment->tracking_number);

        // The customer sees where the parcel is.
        $order = $shipment->order;
        $this->actingAs($this->buyer)->get("/orders/{$order->number}")
            ->assertInertia(fn ($page) => $page->where('order.parcels.0.status', 'picked_up')->where('order.parcels.0.tracking_number', 'DP1234-5678'));

        // The artist can't mark it delivered; the shop team does.
        $this->actingAs($me)->post("/admin/orders/{$order->id}/shipments/{$shipment->id}/delivered")->assertRedirect();
        $this->asAdmin()->post("/admin/orders/{$order->id}/shipments/{$shipment->id}/failed", ['reason' => 'Nobody home'])->assertSessionHasNoErrors();
        $this->assertSame('delivery_failed', $shipment->fresh()->status->value);
        $this->post("/admin/orders/{$order->id}/shipments/{$shipment->id}/delivered")->assertSessionHasNoErrors();
        $this->assertSame('delivered', $shipment->fresh()->status->value);
        $order->refresh();
        $this->assertSame('paid', $order->payment_status->value);
        $this->assertSame('success', $order->payments()->sole()->status->value);

        $this->assertSame(['pending', 'confirmed', 'packed', 'picked_up', 'delivery_failed', 'delivered'],
            $shipment->statusHistory()->orderBy('id')->pluck('to_status')->all());
        $this->assertTrue(Activity::where('subject_type', Shipment::class)->where('subject_id', $shipment->id)->where('causer_id', $me->id)->exists());
    }

    public function test_an_artist_who_cannot_send_it_cancels_and_the_piece_goes_back_on_sale(): void
    {
        $shipment = $this->goingAhead();
        $this->assertSame(0, $this->variant->fresh()->stock);

        $this->actingAs($this->artist->user)->post("/artist/orders/{$shipment->id}/decline", ['reason' => 'no'])->assertSessionHasErrors('reason');
        $this->post("/artist/orders/{$shipment->id}/decline", ['reason' => 'The frame cracked'])->assertRedirect('/artist/orders');

        $this->assertSame('cancelled', $shipment->fresh()->status->value);
        $this->assertSame(1, $this->variant->fresh()->stock);
        $this->assertSame('cancelled', $shipment->order->fresh()->status->value);

        // Cancelling the order afterwards does not put the piece back a second time.
        $this->asAdmin()->post("/admin/orders/{$shipment->order_id}/cancel", ['reason' => 'Trying twice'])->assertSessionHasErrors();
        $this->assertSame(1, $this->variant->fresh()->stock);
    }

    public function test_parcels_not_confirmed_in_time_are_cancelled(): void
    {
        $shipment = $this->goingAhead();
        $this->artisan('shipments:expire')->assertSuccessful();
        $this->assertSame('pending', $shipment->fresh()->status->value);

        $this->travel(49)->hours();
        $this->artisan('shipments:expire')->expectsOutput('1 parcel(s) cancelled.')->assertSuccessful();
        $this->assertSame('cancelled', $shipment->fresh()->status->value);
        $this->assertSame(1, $this->variant->fresh()->stock);
        $this->assertSame('Not confirmed in time', $shipment->fresh()->cancel_reason);
    }
}
