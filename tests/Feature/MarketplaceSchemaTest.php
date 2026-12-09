<?php

namespace Tests\Feature;

use App\Enums\ArtworkStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\PaymentStatus;
use App\Enums\ShipmentStatus;
use App\Enums\TransactionType;
use App\Models\ArtistProfile;
use App\Models\ArtistRegistration;
use App\Models\ArtistTransaction;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\Category;
use App\Models\Material;
use App\Models\Order;
use App\Models\PayoutMethod;
use App\Models\RegistrationPlan;
use App\Models\Review;
use App\Models\Setting;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;

class MarketplaceSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_marketplace_tables_exist()
    {
        $tables = [
            'artist_profiles', 'artist_verifications', 'payout_methods', 'artist_follows',
            'registration_plans', 'coupons', 'coupon_redemptions', 'artist_registrations',
            'tags', 'artworks', 'artwork_variants', 'artwork_material', 'artwork_tag',
            'addresses', 'carts', 'cart_items', 'wishlists', 'artwork_questions',
            'orders', 'shipments', 'order_items', 'order_status_histories', 'returns', 'shipping_rates',
            'payments', 'refunds', 'payouts', 'artist_transactions',
            'reviews', 'copyright_reports', 'certificates', 'settings', 'banners', 'pages', 'notifications',
        ];

        foreach ($tables as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing table: {$table}");
        }
        $this->assertTrue(Schema::hasColumns('categories', ['parent_id', 'name_bn', 'slug', 'type']));
        $this->assertTrue(Schema::hasColumns('users', ['status', 'locale', 'phone_verified_at']));
    }

    public function test_default_settings_plan_and_shipping_rates_are_seeded()
    {
        $this->assertSame(15, Setting::get('commission.minimum_rate'));
        $this->assertNull(Setting::get('registration.fee')); // the active registration plan holds the fee now
        $this->assertFalse(Setting::get('registration.require_payment'));
        $this->assertSame('bn', Setting::get('locale.default'));
        $this->assertSame(['bn', 'en'], Setting::get('locale.available'));
        $this->assertSame('1000.00', RegistrationPlan::first()->fee);
        $this->assertSame(4, DB::table('shipping_rates')->count());

        Setting::set('registration.fee', 500);
        $this->assertSame(500, Setting::get('registration.fee'));
    }

    public function test_commission_rate_never_goes_below_the_minimum()
    {
        $artist = ArtistProfile::factory()->create();
        $this->assertSame(15.0, $artist->effectiveCommissionRate());

        $artist->forceFill(['commission_rate' => 20])->save();
        $this->assertSame(20.0, $artist->fresh()->effectiveCommissionRate());

        $artist->forceFill(['commission_rate' => 5])->save();
        $this->assertSame(15.0, $artist->fresh()->effectiveCommissionRate());
    }

    public function test_status_and_review_fields_cannot_be_mass_assigned()
    {
        $artist = ArtistProfile::factory()->create();
        $artist->update(['status' => 'approved', 'commission_rate' => 1, 'bio' => 'new']);

        $artist->refresh();
        $this->assertSame('draft', $artist->status->value);
        $this->assertNull($artist->commission_rate);
        $this->assertSame('new', $artist->bio);
    }

    public function test_payout_account_numbers_are_encrypted_at_rest()
    {
        $artist = ArtistProfile::factory()->create();
        $method = $artist->payoutMethods()->create([
            'type' => 'bkash', 'account_name' => 'Rafi', 'account_number' => '01700000000',
        ]);

        $raw = DB::table('payout_methods')->where('id', $method->id)->value('account_number');
        $this->assertNotSame('01700000000', $raw);
        $this->assertSame('01700000000', $method->fresh()->account_number);
        $this->assertSame('•••• 0000', $method->maskedNumber());
        $this->assertArrayNotHasKey('account_number', $method->toArray());
        $this->assertArrayNotHasKey('account_fingerprint', $method->toArray());
    }

    public function test_registration_fee_can_stay_due_without_payment()
    {
        $artist = ArtistProfile::factory()->create();
        // Money and status are never mass assigned.
        $registration = new ArtistRegistration;
        $registration->forceFill([
            'artist_profile_id' => $artist->id,
            'registration_plan_id' => RegistrationPlan::first()->id,
            'fee' => 1000, 'discount' => 0, 'amount_due' => 1000, 'status' => 'due',
        ])->save();

        $this->assertSame('due', $registration->fresh()->status->value);
        $this->assertCount(0, $registration->payments);
        $this->assertTrue($artist->registrations->first()->is($registration));
    }

    public function test_category_tree_and_published_scope()
    {
        $parent = Category::create(['name' => 'Painting', 'slug' => 'painting']);
        $child = Category::create(['name' => 'Watercolor', 'slug' => 'watercolor', 'parent_id' => $parent->id]);

        $draft = Artwork::factory()->create(['category_id' => $child->id]);
        $live = Artwork::factory()->published()->create(['category_id' => $child->id]);

        $this->assertTrue($child->parent->is($parent));
        $this->assertTrue($parent->children->first()->is($child));
        $this->assertSame([$live->id], Artwork::published()->pluck('id')->all());
        $this->assertSame(ArtworkStatus::Draft, $draft->fresh()->status);
    }

    public function test_an_order_ties_together_artist_artwork_shipment_payment_and_review()
    {
        $customer = User::factory()->customer()->create();
        $variant = ArtworkVariant::factory()->create(['price' => 5000]);
        $artwork = $variant->artwork;
        $artist = $artwork->artist;

        $artwork->materials()->attach(Material::create(['name' => 'Ink', 'slug' => 'ink']));
        $artwork->tags()->attach(Tag::firstOrCreate(['slug' => 'nature'], ['name' => 'Nature', 'type' => 'subject']));

        $order = Order::create([
            'number' => 'ART-2612-00001', 'user_id' => $customer->id, 'phone' => '01700000001',
            'payment_method' => 'cod', 'payment_status' => 'cod_pending',
            'subtotal' => 5000, 'shipping_total' => 70, 'grand_total' => 5070,
            'shipping_address' => ['district' => 'Dhaka', 'address_line' => 'Road 1'],
            'placed_at' => now(),
        ]);
        $shipment = $order->shipments()->create([
            'artist_profile_id' => $artist->id, 'courier' => 'pathao', 'declared_value' => 5000, 'is_fragile' => true,
        ]);
        $rate = $artist->effectiveCommissionRate();
        $item = $order->items()->create([
            'shipment_id' => $shipment->id, 'artwork_variant_id' => $variant->id, 'artist_profile_id' => $artist->id,
            'title' => $artwork->title, 'unit_price' => 5000, 'quantity' => 1, 'line_total' => 5000,
            'commission_rate' => $rate, 'commission_amount' => 750, 'artist_earning' => 4250,
        ]);
        $order->payments()->create(['gateway' => 'cod', 'amount' => 5070, 'status' => 'initiated']);
        $shipment->statusHistory()->create(['from_status' => 'pending', 'to_status' => 'confirmed']);
        $review = Review::create([
            'artwork_id' => $artwork->id, 'user_id' => $customer->id, 'order_item_id' => $item->id, 'rating' => 5,
        ]);

        $order->refresh();
        $this->assertSame(OrderPaymentStatus::CodPending, $order->payment_status);
        $this->assertSame(ShipmentStatus::Pending, $shipment->fresh()->status);
        $this->assertSame(PaymentStatus::Initiated, $order->payments->first()->status);
        $this->assertSame('Road 1', $order->shipping_address['address_line']);
        $this->assertTrue($order->items->first()->shipment->artist->is($artist));
        $this->assertTrue($customer->orders->first()->is($order));
        $this->assertSame(['ink'], $artwork->materials->pluck('slug')->all());
        $this->assertSame('confirmed', $shipment->statusHistory->first()->to_status);
        $this->assertTrue($review->isVerifiedPurchase());
        $this->assertTrue($item->review->is($review));
        $this->assertSame('pending', $review->fresh()->status);
    }

    public function test_ledger_keeps_running_balance_respects_escrow_and_is_append_only()
    {
        $artist = ArtistProfile::factory()->create();

        ArtistTransaction::record($artist, TransactionType::Sale, 5000, ['available_at' => now()->addDays(7)]);
        ArtistTransaction::record($artist, TransactionType::Commission, -750, ['available_at' => now()->addDays(7)]);
        $adjustment = ArtistTransaction::record($artist, TransactionType::Adjustment, 100);

        $this->assertSame('4350.00', $adjustment->balance_after);
        $this->assertSame(4350.0, $artist->balance());
        $this->assertSame(100.0, $artist->availableBalance());

        $this->travel(8)->days();
        $this->assertSame(4350.0, $artist->availableBalance());

        $this->expectException(LogicException::class);
        $adjustment->update(['amount' => 1]);
    }
}
