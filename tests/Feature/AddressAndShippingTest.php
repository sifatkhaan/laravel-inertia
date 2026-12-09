<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Address;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\ShippingRate;
use App\Models\User;
use App\Services\Shipping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** Address book and delivery charges (step 3.2). */
class AddressAndShippingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Shipping::forgetRates();
    }

    private function address(array $change = []): array
    {
        return $change + [
            'recipient_name' => 'Rumi Akter', 'phone' => '+880 1712-345678', 'division' => 'Dhaka', 'district' => 'Dhaka',
            'upazila' => 'Dhanmondi', 'area' => 'Road 7', 'address_line' => 'House 12, near the lake', 'postcode' => '1205',
        ];
    }

    private function variant(array $artwork = [], ?ArtistProfile $artist = null, int $price = 2000): ArtworkVariant
    {
        $artist ??= ArtistProfile::factory()->approved()->create();
        $art = Artwork::factory()->published()->create($artwork + ['artist_profile_id' => $artist->id]);

        return ArtworkVariant::factory()->create(['artwork_id' => $art->id, 'price' => $price, 'stock' => 3, 'is_active' => true]);
    }

    private function cart(string $query = ''): array
    {
        $props = null;
        $this->get('/cart' . $query)->assertOk()->assertInertia(function ($page) use (&$props) {
            $props = $page->toArray()['props'];
        });

        return $props;
    }

    public function test_people_keep_their_own_address_book(): void
    {
        $this->get('/addresses')->assertRedirect('/login');

        $rumi = User::factory()->create();
        $this->actingAs($rumi)->post('/addresses', $this->address())->assertSessionHasNoErrors();
        $first = $rumi->addresses()->sole();
        $this->assertSame('01712345678', $first->phone);
        $this->assertTrue($first->is_default, 'the first address is the default');

        $this->post('/addresses', $this->address(['label' => 'Office', 'division' => 'Chattogram', 'district' => 'Cumilla', 'is_default' => true]))
            ->assertSessionHasNoErrors();
        $this->assertSame(['Cumilla'], $rumi->addresses()->where('is_default', true)->pluck('district')->all());

        // A district has to be in the chosen division; the phone a Bangladeshi mobile; the postcode 4 digits.
        $this->post('/addresses', $this->address(['division' => 'Khulna', 'district' => 'Dhaka', 'phone' => '12345', 'postcode' => '12']))
            ->assertSessionHasErrors(['district', 'phone', 'postcode']);

        // Making one default moves it; deleting the default passes it on.
        $this->patch("/addresses/{$first->id}/default")->assertSessionHasNoErrors();
        $this->assertTrue($first->fresh()->is_default);
        $this->delete("/addresses/{$first->id}")->assertSessionHasNoErrors();
        $this->assertTrue($rumi->addresses()->sole()->is_default);

        // Somebody else's address can't be seen, changed, made default or deleted.
        $other = User::factory()->create()->addresses()->create($this->address(['phone' => '01812345678', 'is_default' => true]));
        $this->put("/addresses/{$other->id}", $this->address(['recipient_name' => 'Taken']))->assertNotFound();
        $this->patch("/addresses/{$other->id}/default")->assertNotFound();
        $this->delete("/addresses/{$other->id}")->assertNotFound();
        $this->assertSame('Rumi Akter', $other->fresh()->recipient_name);
        $this->get('/addresses')->assertInertia(fn ($page) => $page->has('addresses', 1)->where('addresses.0.district', 'Cumilla'));

        // user_id can't be slipped in, and personal details are not written to the activity log.
        $this->post('/addresses', $this->address(['user_id' => $other->user_id]))->assertSessionHasNoErrors();
        $this->assertSame(2, $rumi->addresses()->count());
        $this->assertSame(0, Activity::where('subject_type', Address::class)->count());

        // A limit on how many.
        for ($i = $rumi->addresses()->count(); $i < \App\Http\Controllers\AddressController::MAX; $i++) {
            $this->post('/addresses', $this->address());
        }
        $this->post('/addresses', $this->address())->assertSessionHasErrors('address');
        $this->assertSame(\App\Http\Controllers\AddressController::MAX, $rumi->addresses()->count());
    }

    public function test_delivery_is_charged_per_artist_parcel_by_zone_weight_and_fragility(): void
    {
        // Seeded bands: inside Dhaka 70 (≤1 kg) / 120, fragile +150 / +250; outside 130 / 180, fragile +200 / +300.
        $nila = ArtistProfile::factory()->approved()->create(['display_name' => 'Nila']);
        $light = $this->variant(['weight_kg' => 0.5], $nila);
        $glass = $this->variant(['weight_kg' => 0.4, 'is_fragile' => true], $nila);
        $other = $this->variant(['weight_kg' => null]); // no weight given: counted as 1 kg

        foreach ([$light, $glass, $other] as $v) {
            $this->post('/cart/items', ['variant_id' => $v->id])->assertSessionHasNoErrors();
        }

        $props = $this->cart();
        $this->assertNull($props['cart']['delivery'], 'nothing is charged before a district is chosen');
        $this->assertEquals(6000, $props['cart']['total']);

        // Nila's parcel: 0.9 kg, fragile → 70 + 150; the other artist's 1 kg → 70.
        $cart = $this->cart('?district=Dhaka')['cart'];
        $this->assertSame('inside_dhaka', $cart['delivery']['zone']);
        $this->assertEquals([220, 70], array_column($cart['delivery']['parcels'], 'total'));
        $this->assertEquals(290, $cart['delivery']['total']);
        $this->assertEquals(6290, $cart['total']);

        // The choice is remembered; outside Dhaka costs more.
        $this->assertEquals(290, $this->cart()['cart']['delivery']['total']);
        $this->assertEquals(130 + 200 + 130, $this->cart('?district=Sylhet')['cart']['delivery']['total']);

        // Two of the heavier piece moves it into the next band.
        $line = collect($this->cart()['cart']['lines'])->firstWhere('artwork.title', $other->artwork->title);
        $this->patch("/cart/items/{$line['id']}", ['quantity' => 2]);
        $this->assertEquals(130 + 200 + 180, $this->cart()['cart']['delivery']['total']);

        // An unknown district is ignored, not trusted.
        $this->assertSame('Sylhet', $this->cart('?district=Atlantis')['cart']['delivery']['district']);
    }

    public function test_a_saved_address_picks_the_delivery_district_but_only_ones_own(): void
    {
        $rumi = User::factory()->create();
        $home = $rumi->addresses()->create($this->address(['district' => 'Gazipur', 'is_default' => true]));
        $stranger = User::factory()->create()->addresses()->create($this->address(['district' => 'Dhaka']));
        $this->actingAs($rumi)->post('/cart/items', ['variant_id' => $this->variant(['weight_kg' => 0.5])->id])->assertSessionHasNoErrors();

        $props = $this->cart();
        $this->assertSame($home->id, $props['destination']['address_id']);
        $this->assertSame('outside_dhaka', $props['cart']['delivery']['zone']);
        $this->assertArrayNotHasKey('phone', $props['addresses'][0], 'the cart only shows what the picker needs');

        // Someone else's address id is ignored.
        $this->assertSame($home->id, $this->cart("?address={$stranger->id}")['destination']['address_id']);
    }

    public function test_admins_set_the_delivery_charges(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::Admin->value);
        $moderator = User::factory()->create();
        $moderator->assignRole(Role::Moderator->value);

        // The password is asked again first.
        $this->actingAs($admin)->get('/admin/settings/shipping')->assertRedirect(route('password.confirm'));

        // Admin panel staff without 'manage settings' can't, and customers never get into the admin panel.
        $this->actingAs($moderator)->withSession(['auth.password_confirmed_at' => time()])
            ->put('/admin/settings/shipping', [])->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/admin/settings/shipping')->assertRedirect();

        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);
        $this->get('/admin/settings/shipping')->assertOk()
            ->assertInertia(fn ($page) => $page->where('settings.inside_districts', ['Dhaka'])->has('settings.bands.inside_dhaka', 2));

        $valid = [
            'bands' => [
                'inside_dhaka' => [['up_to' => null, 'fee' => 150, 'fragile_surcharge' => 300], ['up_to' => 2, 'fee' => 80, 'fragile_surcharge' => 100]],
                'outside_dhaka' => [['up_to' => null, 'fee' => 200, 'fragile_surcharge' => 300]],
            ],
            'inside_districts' => ['Dhaka', 'Gazipur', 'Narayanganj'],
            'default_weight' => 1.5,
        ];
        // Each zone needs exactly one open-ended band; unknown zones and districts are refused.
        $noOpen = $valid;
        $noOpen['bands']['outside_dhaka'][0]['up_to'] = 5;
        $this->put('/admin/settings/shipping', $noOpen)->assertSessionHasErrors('bands.outside_dhaka');
        $this->put('/admin/settings/shipping', ['bands' => $valid['bands'] + ['mars' => []]] + $valid)->assertSessionHasErrors('bands');
        $this->put('/admin/settings/shipping', ['inside_districts' => ['Atlantis']] + $valid)->assertSessionHasErrors('inside_districts.0');
        $this->put('/admin/settings/shipping', ['bands' => ['inside_dhaka' => [['up_to' => null, 'fee' => -5, 'fragile_surcharge' => 0]], 'outside_dhaka' => $valid['bands']['outside_dhaka']]] + $valid)
            ->assertSessionHasErrors('bands.inside_dhaka.0.fee');
        $this->assertSame(4, ShippingRate::count(), 'nothing changed by a refused save');

        $this->put('/admin/settings/shipping', $valid)->assertSessionHasNoErrors();
        $this->assertSame([[0.0, 2.0, 80.0], [2.0, null, 150.0]], ShippingRate::where('zone', 'inside_dhaka')->orderBy('min_weight')->get()
            ->map(fn ($r) => [(float) $r->min_weight, $r->max_weight === null ? null : (float) $r->max_weight, (float) $r->fee])->all());
        $this->assertSame('inside_dhaka', Shipping::zoneFor('Gazipur'));
        // The new charges are used at once, and the change is in the activity log.
        $this->assertEquals(80, app(Shipping::class)->parcel('inside_dhaka', 1.5, false)['total']);
        $this->assertEquals(450, app(Shipping::class)->parcel('inside_dhaka', 3, true)['total']);
        $this->assertTrue(Activity::where('subject_type', ShippingRate::class)->where('causer_id', $admin->id)->exists());
    }
}
