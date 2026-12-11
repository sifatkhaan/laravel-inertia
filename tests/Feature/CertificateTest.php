<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\Certificate;
use App\Models\Order;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use App\Services\ArtistAgreement;
use App\Services\Certificates;
use App\Services\Shipping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Certificates of Authenticity (step 5.2). */
class CertificateTest extends TestCase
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
        Setting::set('order.return_window_days', 7);
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::Admin->value);
        $this->buyer = User::factory()->create(['name' => 'Nila Rahman']);
        $this->buyer->addresses()->create([
            'recipient_name' => 'Nila Rahman', 'phone' => '01712345678', 'division' => 'Dhaka', 'district' => 'Dhaka',
            'address_line' => 'House 12, Road 5', 'is_default' => true,
        ]);
        $this->artist = ArtistProfile::factory()->approved()->create();
        $this->artist->user->assignRole(Role::Artist->value);
        app(ArtistAgreement::class)->accept($this->artist->user, $this->artist, $this->artist->display_name, request());
        $art = Artwork::factory()->published()->create(['artist_profile_id' => $this->artist->id, 'weight_kg' => 0.5, 'year_created' => 2024]);
        $this->variant = ArtworkVariant::factory()->create(['artwork_id' => $art->id, 'type' => 'original', 'price' => 2000, 'stock' => 1, 'is_active' => true]);
    }

    private function asAdmin(): static
    {
        return $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => now()->unix()]);
    }

    private function parcel(bool $delivered = true, ?ArtworkVariant $variant = null): Shipment
    {
        $this->actingAs($this->buyer)->post('/cart/items', ['variant_id' => ($variant ?? $this->variant)->id])->assertSessionHasNoErrors();
        $this->post('/checkout', ['address_id' => $this->buyer->addresses()->value('id'), 'method' => 'cod', 'expected_total' => 2070])->assertSessionHasNoErrors();
        $order = Order::latest('id')->first();
        $this->asAdmin()->post("/admin/orders/{$order->id}/confirm")->assertSessionHasNoErrors();
        $shipment = $order->shipments()->sole();
        $this->actingAs($this->artist->user)->post("/artist/orders/{$shipment->id}/confirm")->assertSessionHasNoErrors();
        $this->post("/artist/orders/{$shipment->id}/pack", ['photos' => [UploadedFile::fake()->image('a.jpg', 800, 600)], 'declared_value' => 2000])->assertSessionHasNoErrors();
        $this->post("/artist/orders/{$shipment->id}/ship", ['courier' => 'pathao', 'tracking_number' => 'DP1234-5678'])->assertSessionHasNoErrors();
        if ($delivered) {
            $this->asAdmin()->post("/admin/orders/{$shipment->order_id}/shipments/{$shipment->id}/delivered")->assertSessionHasNoErrors();
        }

        return $shipment->fresh();
    }

    public function test_an_original_gets_a_certificate_on_delivery_that_anyone_can_check(): void
    {
        $shipment = $this->parcel(false);
        $this->assertSame(0, Certificate::count()); // not before it arrives
        $this->asAdmin()->post("/admin/orders/{$shipment->order_id}/shipments/{$shipment->id}/delivered")->assertSessionHasNoErrors();
        $c = Certificate::sole();
        $this->assertMatchesRegularExpression('/^BB-[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}$/', $c->code);
        $item = $shipment->items()->sole();
        $number = $shipment->order->number;

        // The buyer sees the link and their printable copy, with their name.
        $this->actingAs($this->buyer)->get("/orders/{$number}")
            ->assertInertia(fn ($page) => $page->where('order.parcels.0.items.0.certificate.code', $c->code));
        $this->get("/orders/{$number}/items/{$item->id}/certificate")->assertOk()
            ->assertInertia(fn ($page) => $page->component('Certificates/Show')->where('owner', 'Nila Rahman')->where('certificate.valid', true));
        // The same as a PDF file, and the invoice too.
        $pdf = $this->get("/orders/{$number}/items/{$item->id}/certificate.pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertStringContainsString('attachment;', $pdf->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $this->get("/orders/{$number}/invoice.pdf")->assertOk()->getContent());
        // Nobody else gets the printable copy or the files.
        $this->actingAs(User::factory()->create())->get("/orders/{$number}/items/{$item->id}/certificate")->assertNotFound();
        $this->get("/orders/{$number}/items/{$item->id}/certificate.pdf")->assertNotFound();
        $this->get("/orders/{$number}/invoice.pdf")->assertNotFound();

        // Anyone can check it, typed loosely; the owner is never shown.
        auth()->logout();
        $this->get('/certificates/' . $c->code)->assertOk()
            ->assertInertia(fn ($page) => $page->where('owner', null)->where('certificate.valid', true)->where('certificate.year', 2024)
                ->where('certificate.artist', $this->artist->display_name));
        $loose = strtolower(str_replace(['BB-', '-'], ['', ' '], $c->code));
        $this->get('/certificates?code=' . urlencode($loose))->assertRedirect(route('certificates.show', $c->code));
        $this->get('/certificates?code=BB-AAAA-AAAA-AAAA')->assertOk()->assertInertia(fn ($page) => $page->where('notFound', true));
        $this->get('/certificates/BB-AAAA-AAAA-AAAA')->assertNotFound();
    }

    public function test_prints_get_none_and_a_returned_artwork_loses_it(): void
    {
        $this->variant->update(['type' => 'print']);
        $shipment = $this->parcel();
        $this->assertSame(0, Certificate::count());
        $this->assertNull(Certificates::for($shipment->items()->sole()));

        // An original given back: the certificate stops being valid.
        $art = Artwork::factory()->published()->create(['artist_profile_id' => $this->artist->id, 'weight_kg' => 0.5]);
        $original = ArtworkVariant::factory()->create(['artwork_id' => $art->id, 'type' => 'original', 'price' => 2000, 'stock' => 1, 'is_active' => true]);
        $second = $this->parcel(true, $original);
        $c = Certificate::sole();
        $item = $second->items()->sole();
        $this->actingAs($this->buyer)->post("/orders/{$second->order->number}/items/{$item->id}/return", [
            'reason' => 'damaged', 'details' => 'The glass is cracked across the corner.',
            'refund_to_type' => 'bkash', 'refund_to_number' => '01911223344',
            'photos' => [UploadedFile::fake()->image('crack.jpg', 800, 600)],
        ])->assertSessionHasNoErrors();
        $this->assertTrue($c->fresh()->isValid()); // only asked so far
        $return = $item->returns()->sole();
        $this->asAdmin()->post("/admin/returns/{$return->id}/approve", ['amount' => 2000, 'needs_return' => true])->assertSessionHasNoErrors();
        $this->assertFalse($c->fresh()->isValid());
        $this->get('/certificates/' . $c->code)->assertInertia(fn ($page) => $page->where('certificate.valid', false));
        $this->actingAs($this->buyer)->get("/orders/{$second->order->number}")
            ->assertInertia(fn ($page) => $page->where('order.parcels.0.items.0.certificate', null));
    }

    public function test_codes_are_cleaned_and_unique(): void
    {
        $this->assertSame('BB-ABCD-EFGH-JKLM', Certificates::normalise(' bb abcd efgh jkLM '));
        $this->assertSame('BB-ABCD-EFGH-JKLM', Certificates::normalise('ABCDEFGHJKLM'));
        $this->assertSame('', Certificates::normalise('BB-1234'));
        $codes = collect(range(1, 200))->map(fn () => Certificates::newCode());
        $this->assertCount(200, $codes->unique());
    }
}
