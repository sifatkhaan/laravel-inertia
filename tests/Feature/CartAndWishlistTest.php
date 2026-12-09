<?php

namespace Tests\Feature;

use App\Enums\ArtworkStatus;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\Cart;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Cart, saved artworks and recently viewed (step 3.1). */
class CartAndWishlistTest extends TestCase
{
    use RefreshDatabase;

    private function variant(array $variant = [], array $artwork = [], ?ArtistProfile $artist = null): ArtworkVariant
    {
        $artist ??= ArtistProfile::factory()->approved()->create();
        $art = Artwork::factory()->published()->create($artwork + ['artist_profile_id' => $artist->id]);

        return ArtworkVariant::factory()->create($variant + ['artwork_id' => $art->id, 'price' => 2500, 'stock' => 1, 'is_active' => true]);
    }

    private function cart(): array
    {
        $cart = null;
        $this->get('/cart')->assertOk()->assertInertia(function ($page) use (&$cart) {
            $cart = $page->toArray()['props']['cart'];
        });

        return $cart;
    }

    public function test_a_guest_can_fill_a_cart_and_totals_come_from_current_prices(): void
    {
        Setting::set('order.gift_wrap_fee', 100);
        $original = $this->variant(['price' => 2500]);
        $print = $this->variant(['price' => 800, 'stock' => 5, 'type' => 'print', 'label' => 'A3 print']);

        $this->post('/cart/items', ['variant_id' => $original->id])->assertSessionHasNoErrors();
        $this->post('/cart/items', ['variant_id' => $print->id, 'quantity' => 2])->assertSessionHasNoErrors();
        $this->assertSame(1, Cart::whereNull('user_id')->count());

        $cart = $this->cart();
        $this->assertSame(3, $cart['count']);
        $this->assertEquals(4100, $cart['subtotal']);

        $line = collect($cart['lines'])->firstWhere('quantity', 2);
        $this->patch("/cart/items/{$line['id']}", ['gift_wrap' => true])->assertSessionHasNoErrors();
        $this->assertEquals(200, $this->cart()['gift_wrap_total']);
        $this->assertEquals(4300, $this->cart()['total']);

        // The price is never taken from the cart: a new price shows at once.
        $print->update(['price' => 1000]);
        $this->assertEquals(4500, $this->cart()['subtotal']);
        $this->get('/')->assertInertia(fn ($page) => $page->where('cartCount', 3));
    }

    public function test_stock_limits_and_unbuyable_work_are_refused(): void
    {
        $one = $this->variant();
        $this->post('/cart/items', ['variant_id' => $one->id])->assertSessionHasNoErrors();
        $this->post('/cart/items', ['variant_id' => $one->id])->assertSessionHasErrors('quantity');

        $prints = $this->variant(['stock' => 3]);
        $this->post('/cart/items', ['variant_id' => $prints->id, 'quantity' => 4])->assertSessionHasErrors('quantity');
        $this->post('/cart/items', ['variant_id' => $prints->id, 'quantity' => 99])->assertSessionHasErrors('quantity');

        $soldOut = $this->variant(['stock' => 0]);
        $inactive = $this->variant(['is_active' => false]);
        $draft = $this->variant([], ['status' => ArtworkStatus::Draft, 'published_at' => null]);
        $hidden = $this->variant([], [], ArtistProfile::factory()->create()); // artist not approved
        foreach ([$soldOut, $inactive, $draft, $hidden] as $variant) {
            $this->post('/cart/items', ['variant_id' => $variant->id])->assertSessionHasErrors('cart');
        }
        $this->post('/cart/items', ['variant_id' => 999999])->assertSessionHasErrors('cart');
        $this->post('/cart/items', ['variant_id' => 'abc'])->assertSessionHasErrors('variant_id');

        // An artist can't put their own work in a cart.
        $artist = ArtistProfile::factory()->approved()->create();
        $own = $this->variant([], [], $artist);
        $this->actingAs($artist->user)->post('/cart/items', ['variant_id' => $own->id])->assertSessionHasErrors('cart');
    }

    public function test_sold_or_withdrawn_lines_are_marked_and_quantities_follow_the_stock(): void
    {
        $prints = $this->variant(['stock' => 4]);
        $original = $this->variant();
        $this->post('/cart/items', ['variant_id' => $prints->id, 'quantity' => 4]);
        $this->post('/cart/items', ['variant_id' => $original->id]);

        $prints->update(['stock' => 2]);
        $original->update(['stock' => 0]);
        $cart = $this->cart();
        $lines = collect($cart['lines'])->keyBy('note');
        $this->assertSame(2, $lines['lowered']['quantity']);
        $this->assertFalse($lines['unavailable']['available']);
        $this->assertEquals(5000, $cart['subtotal']); // only what can still be bought
    }

    public function test_nobody_can_touch_another_visitors_cart_lines(): void
    {
        $variant = $this->variant(['stock' => 5]);
        $this->post('/cart/items', ['variant_id' => $variant->id]);
        $line = $this->cart()['lines'][0]['id'];

        $this->flushSession();
        $this->patch("/cart/items/{$line}", ['quantity' => 3])->assertNotFound();
        $this->delete("/cart/items/{$line}")->assertNotFound();
        $other = User::factory()->create();
        $this->actingAs($other)->delete("/cart/items/{$line}")->assertNotFound();
        $this->assertDatabaseHas('cart_items', ['id' => $line, 'quantity' => 1]);
    }

    public function test_a_guest_cart_joins_the_account_cart_after_sign_in(): void
    {
        $user = User::factory()->create();
        $mine = $this->variant(['stock' => 5]);
        $theirs = $this->variant();
        Cart::create(['user_id' => $user->id])->items()->create(['artwork_variant_id' => $mine->id, 'quantity' => 2]);

        $this->post('/cart/items', ['variant_id' => $mine->id]);
        $this->post('/cart/items', ['variant_id' => $theirs->id]);
        $this->actingAs($user);
        $cart = $this->cart();

        $this->assertSame(3, $cart['count']); // 2 kept (not 3) + the guest's other piece
        $this->assertSame(1, Cart::count());
        $this->assertSame(0, Cart::whereNull('user_id')->count());
    }

    public function test_old_guest_carts_are_pruned_but_account_carts_stay(): void
    {
        $old = Cart::create(['session_id' => 'old']);
        $old->forceFill(['updated_at' => now()->subDays(40)])->saveQuietly();
        Cart::create(['session_id' => 'new']);
        $account = Cart::create(['user_id' => User::factory()->create()->id]);
        $account->forceFill(['updated_at' => now()->subDays(400)])->saveQuietly();

        $this->artisan('carts:prune')->assertSuccessful();
        $this->assertSame(['new', null], Cart::orderBy('id')->pluck('session_id')->all());
    }

    public function test_saving_artworks_needs_an_account_and_only_published_work(): void
    {
        $live = $this->variant()->artwork;
        $draft = $this->variant([], ['status' => ArtworkStatus::Draft, 'published_at' => null])->artwork;

        $this->post("/wishlist/{$live->id}")->assertRedirect('/login');
        $this->get('/wishlist')->assertRedirect('/login');

        $user = User::factory()->create();
        $this->actingAs($user)->post("/wishlist/{$live->id}")->assertSessionHasNoErrors();
        $this->post("/wishlist/{$live->id}"); // twice is still once
        $this->post("/wishlist/{$draft->id}")->assertNotFound();
        $this->assertSame([$live->id], $user->wishlist()->pluck('artworks.id')->all());
        $this->get('/')->assertInertia(fn ($page) => $page->where('saved', [$live->id]));

        // Withdrawn later: still listed, marked.
        $live->forceFill(['status' => ArtworkStatus::Archived])->save();
        $this->get('/wishlist')->assertOk()->assertInertia(fn ($page) => $page->component('Wishlist')
            ->has('items.data', 1)->where('unavailable', [$live->id]));

        $this->delete("/wishlist/{$live->id}");
        $this->assertSame(0, $user->wishlist()->count());
        // Another person's list is untouched by my removals.
        $other = User::factory()->create();
        $other->wishlist()->attach($draft->id);
        $this->delete("/wishlist/{$draft->id}");
        $this->assertSame(1, $other->wishlist()->count());
    }

    public function test_recently_viewed_shows_on_the_cart_page_and_pages_stay_out_of_search(): void
    {
        $a = $this->variant()->artwork;
        $b = $this->variant()->artwork;
        $this->get($a->publicUrl(false))->assertOk();
        $this->get($b->publicUrl(false))->assertOk();
        $this->get('/cart')->assertInertia(fn ($page) => $page->component('Cart')
            ->where('recent.0.id', $b->id)->where('recent.1.id', $a->id))
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    }
}
