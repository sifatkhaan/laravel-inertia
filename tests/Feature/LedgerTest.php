<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\ArtistProfile;
use App\Models\ArtistTransaction;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\Order;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use App\Services\ArtistAgreement;
use App\Services\Ledger;
use App\Services\Shipping;
use Illuminate\Http\UploadedFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** The artist's ledger (step 4.1): a delivered sale and its commission, held for the return window, and corrections. */
class LedgerTest extends TestCase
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
        Setting::set('order.return_window_days', 10);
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

    private function asAdmin(): static
    {
        return $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()]);
    }

    /** A cash-on-delivery parcel taken all the way to "picked up". */
    private function sentParcel(): Shipment
    {
        $this->actingAs($this->buyer)->post('/cart/items', ['variant_id' => $this->variant->id])->assertSessionHasNoErrors();
        $this->post('/checkout', ['address_id' => $this->buyer->addresses()->value('id'), 'method' => 'cod', 'expected_total' => 2070])->assertSessionHasNoErrors();
        $order = Order::latest('id')->first();
        $this->asAdmin()->post("/admin/orders/{$order->id}/confirm")->assertSessionHasNoErrors();
        $shipment = $order->shipments()->sole();
        $photos = [UploadedFile::fake()->image('a.jpg', 800, 600), UploadedFile::fake()->image('b.jpg', 800, 600)];
        $this->actingAs($this->artist->user)->post("/artist/orders/{$shipment->id}/confirm")->assertSessionHasNoErrors();
        $this->post("/artist/orders/{$shipment->id}/pack", ['photos' => $photos, 'declared_value' => 2000])->assertSessionHasNoErrors();
        $this->post("/artist/orders/{$shipment->id}/ship", ['courier' => 'pathao', 'tracking_number' => 'DP1234-5678'])->assertSessionHasNoErrors();

        return $shipment->fresh();
    }

    public function test_a_delivered_sale_and_its_commission_are_held_for_the_return_window(): void
    {
        $shipment = $this->sentParcel();
        $item = $shipment->items()->sole();
        $item->forceFill(['gift_wrap_fee' => 100])->save();
        // Nothing is written before the parcel arrives.
        $this->assertSame(0, ArtistTransaction::count());

        $this->asAdmin()->post("/admin/orders/{$shipment->order_id}/shipments/{$shipment->id}/delivered")->assertSessionHasNoErrors();
        $rows = ArtistTransaction::orderBy('id')->get();
        $this->assertSame(['sale', 'commission', 'sale'], $rows->pluck('type')->map->value->all());
        $this->assertEquals([2000, -300, 100], $rows->pluck('amount')->map(fn ($a) => (float) $a)->all());
        $this->assertEquals([2000, 1700, 1800], $rows->pluck('balance_after')->map(fn ($a) => (float) $a)->all());
        $this->assertSame(['sale:item:' . $item->id, 'commission:item:' . $item->id, 'giftwrap:item:' . $item->id], $rows->pluck('entry_key')->all());
        // Held for the longer of escrow (7) and the return window (10).
        $this->assertTrue($rows[0]->available_at->between(now()->addDays(10)->subMinute(), now()->addDays(10)->addMinute()));

        // Running it again never writes the sale twice.
        app(Ledger::class)->delivered($shipment->fresh());
        $this->assertSame(3, ArtistTransaction::count());

        // The artist sees it held, then free to withdraw once the window is over.
        $this->actingAs($this->artist->user)->get('/artist/earnings')->assertOk()->assertInertia(fn ($page) => $page
            ->where('summary.sales', 2100)->where('summary.commission', 300)->where('summary.held', 1800)->where('summary.available', 0)
            ->where('holdDays', 10)->where('rows.data.0.kind', 'giftwrap')->where('rows.data.0.held', true));
        $this->travel(11)->days();
        $this->get('/artist/earnings')->assertInertia(fn ($page) => $page->where('summary.held', 0)->where('summary.available', 1800));
        $this->get('/artist')->assertInertia(fn ($page) => $page->where('balance.available', 1800));

        // Another artist sees only their own (empty) ledger; customers can't open it.
        $this->actingAs($this->approvedArtist()->user)->get('/artist/earnings')->assertInertia(fn ($page) => $page->where('summary.balance', 0)->where('rows.data', []));
        $this->actingAs($this->buyer)->get('/artist/earnings')->assertRedirect();

        // Lines can never be changed or deleted.
        $this->expectException(LogicException::class);
        $rows[1]->update(['amount' => 0]);
    }

    public function test_a_cancelled_parcel_writes_nothing(): void
    {
        $shipment = $this->sentParcel();
        $this->asAdmin()->post("/admin/orders/{$shipment->order_id}/shipments/{$shipment->id}/failed", ['reason' => 'Nobody home'])->assertSessionHasNoErrors();
        $this->assertSame(0, ArtistTransaction::count());
    }

    public function test_the_team_sees_every_ledger_and_can_add_a_correction_with_a_reason(): void
    {
        $shipment = $this->sentParcel();
        $this->asAdmin()->post("/admin/orders/{$shipment->order_id}/shipments/{$shipment->id}/delivered");

        $this->asAdmin()->get('/admin/ledger')->assertOk()->assertInertia(fn ($page) => $page
            ->where('platform.commission_total', 300)->where('platform.owed', 1700)->where('platform.held', 1700)
            ->where('artists.data.0.name', $this->artist->display_name)->where('artists.data.0.available', 0));
        $this->get("/admin/ledger/{$this->artist->id}")->assertOk()->assertInertia(fn ($page) => $page->where('summary.balance', 1700));

        // Corrections: never zero or huge, always with a reason, and the password again.
        $url = "/admin/ledger/{$this->artist->id}/adjust";
        $this->post($url, ['amount' => 0, 'reason' => 'Nothing at all'])->assertSessionHasErrors('amount');
        $this->post($url, ['amount' => 5000000, 'reason' => 'Far too much'])->assertSessionHasErrors('amount');
        $this->post($url, ['amount' => 50, 'reason' => 'x'])->assertSessionHasErrors('reason');
        $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => 0])->post($url, ['amount' => -200, 'reason' => 'Courier damage, half paid by artist'])
            ->assertRedirect('/confirm-password');
        $this->asAdmin()->post($url, ['amount' => -200, 'reason' => 'Courier damage, half paid by artist'])->assertSessionHasNoErrors();
        $row = ArtistTransaction::latest('id')->first();
        $this->assertSame('adjustment', $row->type->value);
        $this->assertEquals(1500, (float) $row->balance_after);
        $this->assertSame($this->admin->id, $row->created_by);
        $this->assertNull($row->available_at);
        $this->assertTrue(Activity::where('event', 'ledger-adjustment')->where('causer_id', $this->admin->id)->exists());

        // People without the payouts permission can't see or change it.
        $moderator = User::factory()->create();
        $moderator->assignRole(Role::Moderator->value);
        $this->actingAs($moderator)->withSession(['auth.password_confirmed_at' => time()])->get('/admin/ledger')->assertForbidden();
        $this->post($url, ['amount' => 1000, 'reason' => 'Give me money'])->assertForbidden();
        $this->actingAs($this->artist->user)->post($url, ['amount' => 1000, 'reason' => 'Give me money'])->assertRedirect();
        $this->assertSame(3, ArtistTransaction::count()); // sale, commission and the one correction
    }
}
