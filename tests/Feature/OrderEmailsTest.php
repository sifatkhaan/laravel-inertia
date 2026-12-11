<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\NewOrderForStaff;
use App\Notifications\OrderUpdate;
use App\Notifications\ParcelForArtist;
use App\Services\ArtistAgreement;
use App\Services\Shipping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Who is told about each order step, and what they are told (step 3.7, email only for now). */
class OrderEmailsTest extends TestCase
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
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::Admin->value);
        $this->buyer = User::factory()->create(['locale' => 'bn']);
        $this->buyer->addresses()->create([
            'recipient_name' => 'Rumi Akter', 'phone' => '01712345678', 'division' => 'Dhaka', 'district' => 'Dhaka',
            'address_line' => 'House 12, Road 5', 'is_default' => true,
        ]);
        $this->artist = ArtistProfile::factory()->approved()->create();
        app(ArtistAgreement::class)->accept($this->artist->user, $this->artist, $this->artist->display_name, request());
        $art = Artwork::factory()->published()->create(['artist_profile_id' => $this->artist->id, 'weight_kg' => 0.5]);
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

    private function asAdmin(): static
    {
        return $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()]);
    }

    private function sentTo(User $user, string $event): bool
    {
        return Notification::sent($user, OrderUpdate::class)->contains(fn ($n) => $n->event === $event)
            || Notification::sent($user, ParcelForArtist::class)->contains(fn ($n) => $n->event === $event);
    }

    public function test_a_cash_on_delivery_order_tells_everyone_at_each_step(): void
    {
        $order = $this->order();
        Notification::assertSentTo($this->buyer, OrderUpdate::class, fn ($n) => $n->event === OrderUpdate::PLACED);
        Notification::assertSentTo($this->admin, NewOrderForStaff::class);
        // The artist hears nothing before the shop team confirms the order.
        Notification::assertNotSentTo($this->artist->user, ParcelForArtist::class);

        $this->asAdmin()->post("/admin/orders/{$order->id}/confirm")->assertSessionHasNoErrors();
        $this->assertTrue($this->sentTo($this->buyer, OrderUpdate::CONFIRMED));
        // The confirmation email carries the invoice as a PDF.
        $mail = Notification::sent($this->buyer, OrderUpdate::class)->first(fn ($n) => $n->event === OrderUpdate::CONFIRMED)->toMail($this->buyer);
        $this->assertCount(1, $mail->rawAttachments);
        $this->assertStringStartsWith('%PDF', $mail->rawAttachments[0]['data']);
        $this->assertSame("invoice-{$order->number}.pdf", $mail->rawAttachments[0]['name']);
        $this->assertTrue($this->sentTo($this->artist->user, ParcelForArtist::NEW));

        $shipment = $order->shipments()->sole();
        $me = $this->artist->user;
        $this->actingAs($me)->post("/artist/orders/{$shipment->id}/confirm");
        $this->post("/artist/orders/{$shipment->id}/pack", ['photos' => [UploadedFile::fake()->image('box.jpg', 800, 600)], 'declared_value' => 2000]);
        $this->post("/artist/orders/{$shipment->id}/ship", ['courier' => 'pathao', 'tracking_number' => 'DP12345'])->assertSessionHasNoErrors();
        Notification::assertSentTo($this->buyer, OrderUpdate::class, fn ($n) => $n->event === OrderUpdate::SHIPPED && $n->shipment->is($shipment));

        $this->asAdmin()->post("/admin/orders/{$order->id}/shipments/{$shipment->id}/delivered")->assertSessionHasNoErrors();
        $this->assertTrue($this->sentTo($this->buyer, OrderUpdate::DELIVERED));
    }

    public function test_the_emails_read_well_and_artists_never_get_the_customers_address(): void
    {
        $order = $this->order();
        $this->asAdmin()->post("/admin/orders/{$order->id}/confirm")->assertSessionHasNoErrors();
        $shipment = $order->shipments()->sole();

        app()->setLocale('bn');
        $toArtist = (string) (new ParcelForArtist($shipment, ParcelForArtist::NEW))->toMail($this->artist->user)->render();
        $this->assertStringContainsString($order->number, $toArtist);
        $this->assertStringNotContainsString('House 12', $toArtist);
        $this->assertStringNotContainsString('01712345678', $toArtist);
        $this->assertStringContainsString(route('artist.orders.show', $shipment->id), $toArtist);

        $toBuyer = (string) (new OrderUpdate($order, OrderUpdate::PLACED))->toMail($this->buyer)->render();
        $this->assertStringContainsString('৳ ২,০৭০', $toBuyer);
        $this->assertStringContainsString(route('orders.show', $order->number), $toBuyer);
    }

    public function test_a_wrong_payment_and_a_cancelled_order_tell_the_customer_and_the_artists_who_saw_it(): void
    {
        $order = $this->order('manual_bkash');
        $this->asAdmin()->post("/admin/orders/{$order->id}/payment/reject", ['reason' => 'No such transaction'])->assertSessionHasNoErrors();
        Notification::assertSentTo($this->buyer, OrderUpdate::class,
            fn ($n) => $n->event === OrderUpdate::PAYMENT_NOT_FOUND && $n->reason === 'No such transaction');
        Notification::assertNotSentTo($this->artist->user, ParcelForArtist::class);

        $this->variant->update(['stock' => 1, 'editions_sold' => 0]);
        $this->variant->artwork->update(['sold_count' => 0]);
        $second = $this->order();
        $this->asAdmin()->post("/admin/orders/{$second->id}/confirm");
        $this->post("/admin/orders/{$second->id}/cancel", ['reason' => 'Customer asked by phone'])->assertSessionHasNoErrors();
        $this->assertTrue($this->sentTo($this->buyer, OrderUpdate::CANCELLED));
        $this->assertTrue($this->sentTo($this->artist->user, ParcelForArtist::CANCELLED));
    }

    public function test_artists_get_one_reminder_and_then_the_parcel_expires(): void
    {
        $order = $this->order();
        $this->asAdmin()->post("/admin/orders/{$order->id}/confirm");

        $this->artisan('shipments:expire')->expectsOutput('0 reminder(s) sent.');
        $this->travel(37)->hours();
        $this->artisan('shipments:expire')->expectsOutput('1 reminder(s) sent.');
        $this->artisan('shipments:expire')->expectsOutput('0 reminder(s) sent.');
        Notification::assertSentToTimes($this->artist->user, ParcelForArtist::class, 2); // new + one reminder

        $this->travel(12)->hours();
        $this->artisan('shipments:expire')->expectsOutput('1 parcel(s) cancelled.');
        $this->assertTrue($this->sentTo($this->artist->user, ParcelForArtist::EXPIRED));
        $this->assertTrue($this->sentTo($this->buyer, OrderUpdate::CANCELLED));
    }
}
