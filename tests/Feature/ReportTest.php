<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\TransactionType;
use App\Models\ArtistProfile;
use App\Models\ArtistTransaction;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\Order;
use App\Models\ReturnRequest;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use App\Services\ArtistAgreement;
use App\Services\Shipping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** Money reports and CSV downloads (step 5.4). */
class ReportTest extends TestCase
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
        Setting::set('order.return_window_days', 7);
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::Admin->value);
        $this->buyer = User::factory()->create(['name' => 'Rumi Akter']);
        $this->buyer->addresses()->create([
            'recipient_name' => 'Rumi Akter', 'phone' => '01712345678', 'division' => 'Dhaka', 'district' => 'Dhaka',
            'address_line' => 'House 12, Road 5', 'is_default' => true,
        ]);
        $this->artist = ArtistProfile::factory()->approved()->create();
        $this->artist->user->assignRole(Role::Artist->value);
        app(ArtistAgreement::class)->accept($this->artist->user, $this->artist, $this->artist->display_name, request());
        $art = Artwork::factory()->published()->create(['artist_profile_id' => $this->artist->id, 'weight_kg' => 0.5, 'title' => 'River Song']);
        $this->variant = ArtworkVariant::factory()->create(['artwork_id' => $art->id, 'price' => 2000, 'stock' => 1, 'is_active' => true]);
    }

    private function asAdmin(?User $user = null): static
    {
        return $this->actingAs($user ?? $this->admin)->withSession(['auth.password_confirmed_at' => now()->unix()]);
    }

    /** One piece (2000 + 70 delivery), cash on delivery, delivered. */
    private function delivered(): Shipment
    {
        $this->actingAs($this->buyer)->post('/cart/items', ['variant_id' => $this->variant->id])->assertSessionHasNoErrors();
        $this->post('/checkout', ['address_id' => $this->buyer->addresses()->value('id'), 'method' => 'cod', 'expected_total' => 2070])->assertSessionHasNoErrors();
        $order = Order::latest('id')->first();
        $this->asAdmin()->post("/admin/orders/{$order->id}/confirm")->assertSessionHasNoErrors();
        $shipment = $order->shipments()->sole();
        $this->actingAs($this->artist->user)->post("/artist/orders/{$shipment->id}/confirm")->assertSessionHasNoErrors();
        $this->post("/artist/orders/{$shipment->id}/pack", ['photos' => [UploadedFile::fake()->image('a.jpg', 800, 600)], 'declared_value' => 2000])->assertSessionHasNoErrors();
        $this->post("/artist/orders/{$shipment->id}/ship", ['courier' => 'pathao', 'tracking_number' => 'DP1234-5678'])->assertSessionHasNoErrors();
        $this->asAdmin()->post("/admin/orders/{$shipment->order_id}/shipments/{$shipment->id}/delivered")->assertSessionHasNoErrors();

        return $shipment->fresh();
    }

    private function today(): string
    {
        return now('Asia/Dhaka')->format('Y-m-d');
    }

    public function test_the_team_sees_sales_commission_and_artist_earnings_for_the_days_picked(): void
    {
        $this->delivered();
        $today = $this->today();

        $this->asAdmin()->get("/admin/reports?from={$today}&to={$today}")->assertOk()
            ->assertInertia(fn ($page) => $page->component('Admin/Reports')
                ->where('platform.orders', 1)
                ->where('platform.items_delivered', 1)
                ->where('platform.sales_delivered', 2000)
                ->where('platform.commission', 300)
                ->where('platform.net', 300)
                ->where('artists.0.name', $this->artist->display_name)
                ->where('artists.0.sales', 2000)
                ->where('artists.0.commission', 300)
                ->where('artists.0.earned', 1700));

        // Other days show nothing; a bad range is refused.
        $this->get('/admin/reports?from=2020-01-01&to=2020-01-31')->assertInertia(fn ($page) => $page
            ->where('platform.orders', 0)->where('platform.commission', 0)->has('artists', 0));
        $this->get('/admin/reports?from=2026-02-10&to=2026-02-01')->assertSessionHasErrors('to');
        $this->get('/admin/reports?from=2024-01-01&to=2026-01-01')->assertSessionHasErrors('to');
        $this->get('/admin/reports?from=2026-02-31&to=2026-03-01')->assertSessionHasErrors('from');
        $this->get('/admin/reports?from=yesterday')->assertSessionHasErrors('from');

        // Only those allowed to see reports.
        $moderator = User::factory()->create();
        $moderator->assignRole(Role::Moderator->value);
        $this->asAdmin($moderator)->get('/admin/reports')->assertForbidden();
        $this->asAdmin($moderator)->get('/admin/reports/export/sales')->assertForbidden();
        $this->actingAs($this->artist->user)->get('/admin/reports')->assertRedirect();
    }

    public function test_downloads_need_the_password_hide_customers_and_are_logged(): void
    {
        $shipment = $this->delivered();
        $today = $this->today();
        $query = "?from={$today}&to={$today}";

        // Without a fresh password: sent to confirm it first.
        $this->flushSession();
        $this->actingAs($this->admin)->get("/admin/reports/export/sales{$query}")->assertRedirect('/confirm-password');

        // Text a spreadsheet would run as a formula is kept as plain text.
        DB::table('order_items')->where('shipment_id', $shipment->id)->update(['title' => '=HYPERLINK("http://evil.test","River")']);

        $sales = $this->asAdmin()->get("/admin/reports/export/sales{$query}");
        $sales->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringContainsString('text/csv', $sales->headers->get('Content-Type'));
        $this->assertStringContainsString('borno-bilash-sales-', $sales->headers->get('Content-Disposition'));
        $csv = $sales->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString($shipment->order->number, $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString('2000', $csv);
        $this->assertStringContainsString('1700', $csv);
        foreach (['01712345678', 'Rumi', 'House 12', $this->buyer->email] as $private) {
            $this->assertStringNotContainsString($private, $csv);
        }

        foreach (['artists', 'ledger', 'refunds'] as $kind) {
            $body = $this->get("/admin/reports/export/{$kind}{$query}")->assertOk()->streamedContent();
            $this->assertStringNotContainsString('01712345678', $body);
        }
        $this->assertStringContainsString($this->artist->display_name, $this->get("/admin/reports/export/artists{$query}")->streamedContent());
        $this->get("/admin/reports/export/payments{$query}")->assertNotFound();

        $logged = Activity::where('log_name', 'security')->where('event', 'report-exported')->get();
        $this->assertCount(5, $logged);
        $this->assertSame('sales', $logged->first()->properties['report']);
        $this->assertSame($this->admin->id, $logged->first()->causer_id);
    }

    public function test_a_refund_gives_the_commission_back(): void
    {
        $shipment = $this->delivered();
        $item = $shipment->items()->sole();
        $this->actingAs($this->buyer)->post("/orders/{$shipment->order->number}/items/{$item->id}/return", [
            'reason' => 'damaged', 'details' => 'The glass is cracked across the corner.',
            'refund_to_type' => 'bkash', 'refund_to_number' => '01911223344',
            'photos' => [UploadedFile::fake()->image('crack.jpg', 800, 600)],
        ])->assertSessionHasNoErrors();
        $return = ReturnRequest::sole();
        $this->asAdmin()->post("/admin/returns/{$return->id}/approve", ['amount' => 2000, 'needs_return' => true])->assertSessionHasNoErrors();
        $this->post("/admin/returns/{$return->id}/received", ['restock' => true])->assertSessionHasNoErrors();
        $this->post("/admin/returns/{$return->id}/refund", ['reference' => 'RFD12345'])->assertSessionHasNoErrors();

        $today = $this->today();
        $this->get("/admin/reports?from={$today}&to={$today}")->assertInertia(fn ($page) => $page
            ->where('platform.refunds', 2000)
            ->where('platform.refunds_count', 1)
            ->where('platform.commission_back', 300)
            ->where('platform.net', 0)
            ->where('artists.0.refunds', 1700)
            ->where('artists.0.earned', 0));

        $refunds = $this->get("/admin/reports/export/refunds?from={$today}&to={$today}")->streamedContent();
        $this->assertStringContainsString('RFD12345', $refunds);
        $this->assertStringContainsString($shipment->order->number, $refunds);
        $this->assertStringNotContainsString('01911223344', $refunds);
    }

    public function test_an_artist_downloads_only_their_own_lines(): void
    {
        $this->delivered();
        $other = ArtistProfile::factory()->approved()->create();
        ArtistTransaction::record($other, TransactionType::Adjustment, 500, ['description' => 'Other artist bonus']);
        $today = $this->today();

        $this->actingAs($this->artist->user)->get('/artist/earnings')->assertOk()
            ->assertInertia(fn ($page) => $page->where('reportTo', $today)->where('maxDays', 366));

        $ledger = $this->get("/artist/earnings/export/ledger?from={$today}&to={$today}")->assertOk()->streamedContent();
        $this->assertStringContainsString('River Song', $ledger);
        $this->assertStringNotContainsString('Other artist bonus', $ledger);

        $sales = $this->get("/artist/earnings/export/sales?from={$today}&to={$today}")->assertOk()->streamedContent();
        $this->assertStringContainsString('River Song', $sales);
        $this->assertStringNotContainsString('01712345678', $sales);
        $this->get('/artist/earnings/export/refunds')->assertNotFound();
        $this->get('/artist/earnings/export/ledger?from=2026-03-10&to=2026-03-01')->assertSessionHasErrors('to');

        $this->assertDatabaseHas('activity_log', ['log_name' => 'security', 'event' => 'report-exported', 'causer_id' => $this->artist->user->id]);
        $this->actingAs($this->buyer)->get('/artist/earnings/export/ledger')->assertRedirect();
    }
}
