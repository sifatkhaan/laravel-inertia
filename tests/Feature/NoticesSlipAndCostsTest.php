<?php

namespace Tests\Feature;

use App\Enums\ArtworkStatus;
use App\Enums\Role;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\Offer;
use App\Models\Order;
use App\Models\ReturnRequest;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use App\Notifications\OrderUpdate;
use App\Notifications\StaffLoginCode;
use App\Notifications\TeamAccessChanged;
use App\Services\ArtistAgreement;
use App\Services\Shipping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The bell, the packing slip, "sold elsewhere" and what returned artworks cost to bring back. */
class NoticesSlipAndCostsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $buyer;

    private ArtistProfile $artist;

    private Artwork $art;

    private ArtworkVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('originals');
        Shipping::forgetRates();
        Setting::set('order.cod_max_amount', 10000);
        Setting::set('order.return_window_days', 7);
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::Admin->value);
        $this->buyer = User::factory()->create();
        $this->buyer->addresses()->create([
            'recipient_name' => 'Rumi Akter', 'phone' => '01712345678', 'division' => 'Dhaka', 'district' => 'Dhaka',
            'address_line' => 'House 12, Road 5', 'is_default' => true,
        ]);
        $this->artist = ArtistProfile::factory()->approved()->create();
        $this->artist->user->assignRole(Role::Artist->value);
        app(ArtistAgreement::class)->accept($this->artist->user, $this->artist, $this->artist->display_name, request());
        $this->art = Artwork::factory()->published()->create(['artist_profile_id' => $this->artist->id, 'weight_kg' => 0.5]);
        $this->art->forceFill(['reviewed_at' => now()])->save();
        $this->variant = ArtworkVariant::factory()->create(['artwork_id' => $this->art->id, 'type' => 'original', 'price' => 2000, 'stock' => 1, 'is_active' => true]);
    }

    private function asAdmin(): static
    {
        return $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()]);
    }

    private function order(): Order
    {
        $this->actingAs($this->buyer)->post('/cart/items', ['variant_id' => $this->variant->id])->assertSessionHasNoErrors();
        $this->post('/checkout', ['address_id' => $this->buyer->addresses()->value('id'), 'method' => 'cod', 'expected_total' => 2070])->assertSessionHasNoErrors();

        return Order::latest('id')->first();
    }

    private function goingAhead(): Shipment
    {
        $order = $this->order();
        $this->asAdmin()->post("/admin/orders/{$order->id}/confirm")->assertSessionHasNoErrors();

        return $order->shipments()->sole();
    }

    public function test_emails_to_a_member_also_show_under_the_bell(): void
    {
        $order = $this->order();
        $notice = $this->buyer->notifications()->sole();
        $this->assertSame("/orders/{$order->number}", $notice->data['url']);
        $this->assertStringContainsString($order->number, $notice->data['title']);
        $this->assertSame(['title', 'url'], array_keys($notice->data)); // nothing else from the email

        $this->actingAs($this->buyer)->get('/notifications')->assertOk()->assertInertia(fn ($page) => $page
            ->component('Account/Notifications')->where('notices.data.0.read', false)->has('notices.data', 1)->where('noticeCount', 1));

        // Nobody opens someone else's notice.
        $this->actingAs($this->artist->user)->post("/notifications/{$notice->id}/open")->assertNotFound();
        $this->assertNull($notice->fresh()->read_at);

        $this->actingAs($this->buyer)->post("/notifications/{$notice->id}/open")->assertRedirect("/orders/{$order->number}");
        $this->assertNotNull($notice->fresh()->read_at);

        $this->buyer->notify(new OrderUpdate($order, OrderUpdate::CONFIRMED));
        $this->assertSame(1, $this->buyer->unreadNotifications()->count());
        $this->post('/notifications/read-all')->assertRedirect();
        $this->assertSame(0, $this->buyer->unreadNotifications()->count());

        $this->post('/logout');
        $this->get('/notifications')->assertRedirect('/login');
    }

    public function test_codes_and_other_sites_never_reach_the_bell_and_old_notices_go(): void
    {
        $this->admin->notifyNow(new StaffLoginCode('123456', 10, '127.0.0.1'));
        $this->assertSame(0, $this->admin->notifications()->count());

        $notice = $this->buyer->notifications()->create(['id' => (string) \Illuminate\Support\Str::uuid(), 'type' => 'x', 'data' => ['title' => 'Hi', 'url' => '//evil.example']]);
        $this->actingAs($this->buyer)->from('/notifications')->post("/notifications/{$notice->id}/open")->assertRedirect('/notifications');

        $notice->forceFill(['created_at' => now()->subDays(91)])->save();
        $this->artisan('notices:prune')->assertSuccessful();
        $this->assertModelMissing($notice);
    }

    public function test_a_removed_moderator_loses_the_teams_notices(): void
    {
        $this->buyer->syncRoles([Role::Moderator->value]);
        $this->buyer->notify(new TeamAccessChanged(true));
        $this->assertSame('/admin/dashboard', $this->buyer->notifications()->sole()->data['url']);
        $this->asAdmin()->delete("/admin/team/{$this->buyer->id}")->assertSessionHasNoErrors();
        $this->assertSame(0, $this->buyer->notifications()->where('data->url', 'like', '/admin%')->count());
    }

    public function test_the_packing_slip_is_only_for_the_artist_and_only_while_the_address_is_needed(): void
    {
        $s = $this->goingAhead();
        $url = "/artist/orders/{$s->id}/slip.pdf";
        $this->actingAs($this->artist->user)->get($url)->assertNotFound(); // not confirmed yet
        $this->post("/artist/orders/{$s->id}/confirm")->assertSessionHasNoErrors();
        $pdf = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertStringContainsString('no-store', $pdf->headers->get('Cache-Control'));

        $other = ArtistProfile::factory()->approved()->create();
        $other->user->assignRole(Role::Artist->value);
        $this->actingAs($other->user)->get($url)->assertNotFound();

        $s->forceFill(['status' => 'delivered', 'delivered_at' => now()])->save();
        $this->actingAs($this->artist->user)->get($url)->assertNotFound();
    }

    public function test_the_slip_shows_the_address_and_the_amount_to_collect_but_no_other_prices(): void
    {
        $s = $this->goingAhead();
        // A coupon and gift wrap change what the courier must collect: 2000 + 50 - 200 + 70.
        $s->items()->update(['gift_wrap_fee' => 50]);
        $s->order->forceFill(['discount_total' => 200, 'gift_wrap_total' => 50, 'grand_total' => 1920])->save();
        $s = $s->fresh(['order', 'artist', 'items.variant.artwork']);
        $this->assertSame(1920.0, $s->codAmount());

        app()->setLocale('en');
        $html = view('pdf.packing-slip', ['shipment' => $s, 'address' => $s->order->shipping_address, 'codAmount' => $s->codAmount()])->render();
        $this->assertStringContainsString('Rumi Akter', $html);
        $this->assertStringContainsString('1,920', $html);
        $this->assertStringNotContainsString('2,000', $html);

        $s->order->forceFill(['payment_method' => 'manual_bkash'])->save();
        $this->assertNull($s->fresh()->codAmount());
    }

    public function test_an_artist_marks_an_original_as_sold_elsewhere(): void
    {
        $print = ArtworkVariant::factory()->create(['artwork_id' => $this->art->id, 'type' => 'print', 'price' => 500, 'stock' => 5, 'is_active' => true]);
        $offer = Offer::create(['user_id' => $this->buyer->id, 'artist_profile_id' => $this->artist->id, 'artwork_variant_id' => $this->variant->id,
            'list_price' => 2000, 'amount' => 1800, 'status' => Offer::PENDING, 'expires_at' => now()->addDay()]);
        $url = "/artist/artworks/{$this->art->id}/sold-elsewhere";

        $other = ArtistProfile::factory()->approved()->create();
        $other->user->assignRole(Role::Artist->value);
        $this->actingAs($other->user)->post($url)->assertNotFound();

        $this->actingAs($this->artist->user)->post($url)->assertSessionHasNoErrors();
        $this->assertSame(0, (int) $this->variant->fresh()->stock);
        $this->assertSame(5, (int) $print->fresh()->stock);
        $this->assertSame(ArtworkStatus::Approved, $this->art->fresh()->status);
        $this->assertSame(Offer::REJECTED, $offer->fresh()->status);
        $this->assertSame(1, $this->buyer->notifications()->count());
        $this->post($url)->assertStatus(409); // already marked

        $this->actingAs($this->buyer)->post('/cart/items', ['variant_id' => $this->variant->id])->assertSessionHasErrors();

        $this->actingAs($this->artist->user)->delete($url)->assertSessionHasNoErrors();
        $this->assertSame(1, (int) $this->variant->fresh()->stock);
        $this->assertNull($this->art->fresh()->sold_elsewhere_at);
        $this->delete($url)->assertStatus(409);
    }

    public function test_a_piece_sold_here_cant_be_marked_or_put_back_by_the_artist(): void
    {
        $this->order();
        $url = "/artist/artworks/{$this->art->id}/sold-elsewhere";
        $this->actingAs($this->artist->user)->post($url)->assertStatus(409);
        $this->delete($url)->assertStatus(409);
        $this->assertSame(0, (int) $this->variant->fresh()->stock);
    }

    public function test_the_return_courier_cost_comes_off_what_we_kept(): void
    {
        $s = $this->goingAhead();
        $s->forceFill(['status' => 'delivered', 'delivered_at' => now()])->save();
        $return = ReturnRequest::create(['order_item_id' => $s->items()->value('id'), 'user_id' => $this->buyer->id, 'reason' => 'damaged', 'details' => 'Torn corner',
            'refund_to_type' => 'bkash', 'refund_to_number' => '01911223344', 'status' => 'approved', 'refund_amount' => 1500, 'needs_return' => true]);
        $net = fn () => app(\App\Services\Reports::class)->platform(...array_slice(\App\Services\Reports::range(null, null), 0, 2));
        $before = $net()['net'];

        $this->asAdmin()->post("/admin/returns/{$return->id}/courier-cost", ['courier_cost' => 100])->assertSessionHasErrors('return'); // not back yet
        $this->post("/admin/returns/{$return->id}/received", ['restock' => false, 'courier_cost' => -5])->assertSessionHasErrors('courier_cost');
        $this->post("/admin/returns/{$return->id}/received", ['restock' => false])->assertSessionHasNoErrors();
        $this->assertNull($return->fresh()->return_courier_cost);
        $this->post("/admin/returns/{$return->id}/courier-cost", ['courier_cost' => 130.5])->assertSessionHasNoErrors();

        $this->assertSame(130.5, $net()['return_courier']);
        $this->assertEqualsWithDelta($before - 130.5, $net()['net'], 0.001);

        $this->buyer->assignRole(Role::Admin->value); // nobody handles their own order
        $this->actingAs($this->buyer)->withSession(['auth.password_confirmed_at' => time()])
            ->post("/admin/returns/{$return->id}/courier-cost", ['courier_cost' => 1])->assertSessionHasErrors('return');
        $this->assertSame('130.50', $return->fresh()->return_courier_cost);
    }

    public function test_the_courier_cost_can_be_entered_when_the_artwork_arrives(): void
    {
        $s = $this->goingAhead();
        $return = ReturnRequest::create(['order_item_id' => $s->items()->value('id'), 'user_id' => $this->buyer->id, 'reason' => 'damaged', 'details' => 'Torn corner',
            'refund_to_type' => 'bkash', 'refund_to_number' => '01911223344', 'status' => 'approved', 'refund_amount' => 1500, 'needs_return' => true]);
        $this->asAdmin()->post("/admin/returns/{$return->id}/received", ['restock' => false, 'courier_cost' => 90])->assertSessionHasNoErrors();
        $this->assertSame('90.00', $return->fresh()->return_courier_cost);
    }
}
