<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Services\ArtistAgreement;
use App\Services\Shipping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The admin and artist dashboards: right numbers, and only what each person may see. */
class DashboardTest extends TestCase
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

    /** One cash on delivery order of 2000 + 70 delivery. */
    private function order(): Order
    {
        $this->actingAs($this->buyer)->post('/cart/items', ['variant_id' => $this->variant->id])->assertSessionHasNoErrors();
        $this->post('/checkout', ['address_id' => $this->buyer->addresses()->value('id'), 'method' => 'cod', 'expected_total' => 2070])->assertSessionHasNoErrors();

        return Order::latest('id')->first();
    }

    public function test_admin_sees_sales_chart_todo_list_and_latest_orders(): void
    {
        $order = $this->order();

        $this->actingAs($this->admin)->get('/admin/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Dashboard')
            ->where('period', '30d')
            ->where('canSeeMoney', true)
            ->where('stats.orders.value', 1)
            ->where('stats.sales.value', 2070)
            ->where('stats.artworks.value', 1)
            ->where('stats.artists.value', 1)
            ->has('series', 30)
            ->where('series.29.value', 2070)
            ->where('series.29.count', 1)
            ->where('topArtists.0.name', $this->artist->display_name)
            ->where('topArtists.0.total', 2000)
            ->where('topArtists.0.previous', 0)
            ->where('topCategories.0.total', 2000)
            ->where('recentOrders.0.id', $order->id)
            ->where('attention', fn ($items) => collect($items)->firstWhere('key', 'cod')['count'] === 1 && collect($items)->firstWhere('key', 'cod')['level'] === 'urgent')
        );
    }

    public function test_the_period_switch_changes_the_chart_and_ignores_unknown_values(): void
    {
        $this->order();

        $this->actingAs($this->admin)->get('/admin/dashboard?period=12m')->assertInertia(fn (Assert $page) => $page
            ->where('period', '12m')->where('monthly', true)->has('series', 12)->where('series.11.value', 2070));
        $this->get('/admin/dashboard?period=7d')->assertInertia(fn (Assert $page) => $page->has('series', 7));
        $this->get('/admin/dashboard?period=../../etc')->assertInertia(fn (Assert $page) => $page->where('period', '30d'));
    }

    public function test_a_moderator_sees_no_money_and_only_their_own_queues(): void
    {
        $this->order();
        $mod = User::factory()->create();
        $mod->assignRole(Role::Moderator->value);

        $this->actingAs($mod)->get('/admin/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('canSeeMoney', false)
            ->missing('stats.sales')
            ->missing('stats.earnings')
            ->missing('stats.orders')
            ->missing('series')
            ->missing('topArtists')
            ->missing('recentOrders')
            ->where('attention', fn ($items) => collect($items)->pluck('key')->sort()->values()->all() === ['artworks', 'copyright', 'messages', 'reviews'])
        );
    }

    public function test_customers_and_artists_cannot_open_the_admin_dashboard(): void
    {
        $this->actingAs($this->buyer)->get('/admin/dashboard')->assertRedirect();
        $this->actingAs($this->artist->user)->get('/admin/dashboard')->assertRedirect();
    }

    public function test_artist_sees_only_their_own_sales_and_work_waiting(): void
    {
        $this->order();
        $other = ArtistProfile::factory()->approved()->create();
        $other->user->assignRole(Role::Artist->value);
        app(ArtistAgreement::class)->accept($other->user, $other, $other->display_name, request());

        $this->actingAs($this->artist->user)->get('/artist')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('ArtistPanel/Dashboard')
            ->where('overview.stats.sales.value', 2000)
            ->where('overview.stats.sold.value', 1)
            ->has('overview.series', 30)
            ->where('overview.recentOrders.0.number', Order::latest('id')->value('number'))
            ->where('overview.artworkStatus.0.key', 'on_sale')
        );

        $this->actingAs($other->user)->get('/artist?period=90d')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('overview.period', '90d')
            ->where('overview.stats.sales.value', 0)
            ->where('overview.stats.earnings.value', 0)
            ->has('overview.recentOrders', 0)
            ->has('overview.topArtworks', 0)
        );
    }
}
