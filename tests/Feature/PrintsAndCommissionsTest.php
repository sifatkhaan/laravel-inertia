<?php

namespace Tests\Feature;

use App\Enums\ArtworkStatus;
use App\Enums\Role;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\CommissionRequest;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\CommissionUpdate;
use App\Notifications\NewWorkFromArtist;
use App\Services\ArtistAgreement;
use App\Services\Shipping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Prints and limited editions, and custom artworks (step 5.5). */
class PrintsAndCommissionsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $buyer;

    private ArtistProfile $artist;

    private Artwork $artwork;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Shipping::forgetRates();
        Setting::set('order.cod_max_amount', 100000);
        // These tests are about the flow without an advance; CommissionDepositTest covers the advance.
        Setting::set('commission.deposit_percent', 0);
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
        $this->artwork = Artwork::factory()->published()->create(['artist_profile_id' => $this->artist->id, 'weight_kg' => 0.5, 'title' => 'River Song']);
        ArtworkVariant::factory()->create(['artwork_id' => $this->artwork->id, 'type' => 'original', 'label' => 'Original', 'price' => 20000, 'stock' => 1, 'is_active' => true]);
    }

    private function addPrint(array $data)
    {
        return $this->actingAs($this->artist->user)->post("/artist/artworks/{$this->artwork->id}/prints", $data + ['is_active' => true]);
    }

    /** Puts the variant in the buyer's cart and places a cash-on-delivery order. */
    private function buy(User $buyer, ArtworkVariant $variant, int $quantity = 1): Order
    {
        if (!$buyer->addresses()->exists()) {
            $buyer->addresses()->create(['recipient_name' => 'Buyer', 'phone' => '01812345678', 'division' => 'Dhaka', 'district' => 'Dhaka', 'address_line' => 'House 1', 'is_default' => true]);
        }
        $this->actingAs($buyer)->post('/cart/items', ['variant_id' => $variant->id, 'quantity' => $quantity])->assertSessionHasNoErrors();
        $total = $this->get('/checkout')->viewData('page')['props']['cart']['total'];
        $this->post('/checkout', ['address_id' => $buyer->addresses()->value('id'), 'method' => 'cod', 'expected_total' => $total])->assertSessionHasNoErrors();

        return Order::where('user_id', $buyer->id)->latest('id')->firstOrFail();
    }

    public function test_an_artist_adds_open_and_numbered_prints_and_buyers_get_numbered_copies(): void
    {
        // Checks: label without links, sensible price, a size for a numbered edition.
        $this->addPrint(['label' => 'See www.x.com', 'price' => 50, 'limited' => true])->assertSessionHasErrors(['label', 'price', 'edition_size']);
        $this->addPrint(['label' => 'A4 print on paper', 'price' => 1500, 'limited' => false, 'stock' => 10])->assertSessionHasNoErrors();
        $this->addPrint(['label' => 'A3 signed print', 'price' => 4000, 'limited' => true, 'edition_size' => 3])->assertSessionHasNoErrors();
        $open = ArtworkVariant::where('label', 'A4 print on paper')->sole();
        $limited = ArtworkVariant::where('label', 'A3 signed print')->sole();
        $this->assertSame(3, (int) $limited->stock);
        $this->assertSame('print', $limited->type);

        // Another artist can't touch these prints.
        $other = ArtistProfile::factory()->approved()->create();
        $other->user->assignRole(Role::Artist->value);
        $this->actingAs($other->user)->put("/artist/artworks/{$this->artwork->id}/prints/{$limited->id}", ['label' => 'Mine', 'price' => 100, 'limited' => false, 'stock' => 1, 'is_active' => true])->assertNotFound();

        // The page offers the original and both prints.
        $this->get("/art/{$this->artwork->slug}")->assertInertia(fn ($page) => $page->has('editions', 3)->where('editions.0.type', 'original'));

        // A numbered print: one copy per order, each with its own number.
        $this->actingAs($this->buyer)->post('/cart/items', ['variant_id' => $limited->id, 'quantity' => 2])->assertSessionHasErrors('quantity');
        $first = $this->buy($this->buyer, $limited);
        $second = $this->buy(User::factory()->create(), $limited);
        $this->assertSame([1, 2], OrderItem::where('artwork_variant_id', $limited->id)->orderBy('id')->pluck('edition_number')->map(fn ($n) => (int) $n)->all());
        $this->assertStringContainsString('(1/3)', $first->items()->value('title'));
        $this->assertSame(1, (int) $limited->fresh()->stock);

        // The edition size is fixed once sold.
        $this->actingAs($this->artist->user)->put("/artist/artworks/{$this->artwork->id}/prints/{$limited->id}", ['label' => 'A3 signed print', 'price' => 4000, 'limited' => true, 'edition_size' => 10, 'is_active' => true])
            ->assertSessionHasErrors('edition_size');

        // A cancelled order frees its number for the next buyer.
        $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => now()->unix()])
            ->post("/admin/orders/{$first->id}/cancel", ['reason' => 'Customer asked to cancel.'])->assertSessionHasNoErrors();
        $third = $this->buy(User::factory()->create(), $limited);
        $this->assertSame(1, (int) $third->items()->value('edition_number'));

        // Open prints sell in any quantity up to the stock, without numbers.
        $order = $this->buy(User::factory()->create(), $open, 3);
        $this->assertNull($order->items()->value('edition_number'));
        $this->assertSame(7, (int) $open->fresh()->stock);
    }

    public function test_a_sold_original_with_prints_still_shows_prints_in_the_shop(): void
    {
        $this->addPrint(['label' => 'A4 print on paper', 'price' => 1500, 'limited' => false, 'stock' => 10])->assertSessionHasNoErrors();
        $this->artwork->variants()->where('type', 'original')->update(['stock' => 0]);

        $this->get('/shop')->assertOk()->assertInertia(fn ($page) => $page->where('items.data.0.prints_from', fn ($v) => (float) $v === 1500.0));
    }

    public function test_a_customer_asks_for_a_custom_artwork_and_only_they_can_buy_it(): void
    {
        // Only artists who take requests.
        $this->actingAs($this->buyer)->get("/artists/{$this->artist->slug}/custom")->assertNotFound();
        $this->actingAs($this->artist->user)->put('/artist/commissions/settings', ['accepts' => true, 'min_price' => 5000, 'note' => 'Portraits and landscapes.'])->assertSessionHasNoErrors();
        $this->get("/artists/{$this->artist->slug}")->assertInertia(fn ($page) => $page->where('commissions.min_price', 5000));

        // The request: checked, contacts hidden, one open per artist.
        $this->actingAs($this->buyer)->get("/artists/{$this->artist->slug}/custom")->assertOk();
        $send = fn (array $over = []) => $this->actingAs($this->buyer)->post("/artists/{$this->artist->slug}/custom", $over + [
            'brief' => 'A painting of our village pond at sunset, warm colours. Call me on 01712345678.', 'budget' => 8000,
        ]);
        $send(['budget' => 3000])->assertSessionHasErrors('budget');
        $send(['brief' => 'Too short'])->assertSessionHasErrors('brief');
        $send()->assertRedirect('/custom-requests');
        $request = CommissionRequest::sole();
        $this->assertStringNotContainsString('01712345678', $request->brief);
        $this->assertSame(CommissionRequest::REQUESTED, $request->status);
        Notification::assertSentTo($this->artist->user, CommissionUpdate::class, fn ($n) => $n->event === CommissionUpdate::REQUESTED);
        $send()->assertSessionHasErrors('brief');
        $this->actingAs($this->artist->user)->post("/artists/{$this->artist->slug}/custom", ['brief' => str_repeat('My own work please. ', 3), 'budget' => 8000])->assertSessionHasErrors('brief');

        // The artist sees a short name only, and sends a price.
        $this->actingAs($this->artist->user)->get('/artist/commissions')->assertOk()->assertDontSee('01712345678')
            ->assertInertia(fn ($page) => $page->where('requests.0.customer', 'Rumi A.'));
        $this->post("/artist/commissions/{$request->id}/quote", ['price' => 9000, 'days' => 14, 'note' => 'Happy to.'])->assertSessionHasNoErrors();
        Notification::assertSentTo($this->buyer, CommissionUpdate::class, fn ($n) => $n->event === CommissionUpdate::QUOTED);

        // Only the customer accepts; a stranger gets nothing.
        $this->actingAs(User::factory()->create())->post("/custom-requests/{$request->id}/accept")->assertNotFound();
        $this->actingAs($this->buyer)->post("/custom-requests/{$request->id}/accept")->assertSessionHasNoErrors();
        $this->assertSame(CommissionRequest::MAKING, $request->fresh()->status);

        // The artist links a new draft as the finished piece; an artwork on sale can't be used.
        $this->actingAs($this->artist->user)->post("/artist/commissions/{$request->id}/attach", ['artwork_id' => $this->artwork->id])->assertSessionHasErrors('artwork_id');
        $piece = Artwork::factory()->create(['artist_profile_id' => $this->artist->id, 'status' => ArtworkStatus::Draft, 'title' => 'Village Pond']);
        $piece->variants()->create(['type' => 'original', 'label' => 'Original', 'price' => 1, 'stock' => 1, 'is_active' => true]);
        $this->post("/artist/commissions/{$request->id}/attach", ['artwork_id' => $piece->id])->assertSessionHasNoErrors();
        $piece->refresh();
        $this->assertSame($this->buyer->id, $piece->reserved_for_user_id);
        $this->assertEquals(9000, $piece->variants()->where('type', 'original')->value('price'));

        // The team approves it: the customer is told, followers are not, and it stays out of the shop.
        $follower = User::factory()->create();
        \DB::table('artist_follows')->insert(['artist_profile_id' => $this->artist->id, 'user_id' => $follower->id, 'notify' => true, 'created_at' => now(), 'updated_at' => now()]);
        // (Approval itself needs processed photos; here the approved state is set and the same hook is called.)
        $piece->forceFill(['status' => ArtworkStatus::Approved, 'published_at' => now()])->save();
        \App\Services\Followers::announce($piece->fresh());
        \App\Services\CommissionDesk::approved($piece->fresh());
        $this->assertSame(CommissionRequest::READY, $request->fresh()->status);
        Notification::assertSentTo($this->buyer, CommissionUpdate::class, fn ($n) => $n->event === CommissionUpdate::READY);
        Notification::assertNotSentTo($follower, NewWorkFromArtist::class);

        $this->get('/shop')->assertInertia(fn ($page) => $page->where('items.data', fn ($data) => collect($data)->pluck('id')->doesntContain($piece->id)));
        $this->actingAs(User::factory()->create())->get("/art/{$piece->slug}")->assertNotFound();
        $this->post('/cart/items', ['variant_id' => $piece->variants()->value('id')])->assertSessionHasErrors('cart');

        // The customer buys it at the agreed price, through the usual checkout.
        $this->actingAs($this->buyer)->get("/art/{$piece->slug}")->assertOk()->assertInertia(fn ($page) => $page->where('madeForYou', true));
        $order = $this->buy($this->buyer, $piece->variants()->sole());
        $this->assertEquals(9000, $order->items()->value('unit_price'));
        $this->actingAs($this->buyer)->post("/custom-requests/{$request->id}/cancel")->assertSessionHasErrors('request');

        // The artist can't change the agreed price.
        $this->actingAs($this->artist->user)->put("/artist/artworks/{$piece->id}", ['price' => 50000]);
        $this->assertEquals(9000, $piece->variants()->where('type', 'original')->value('price'));
    }

    public function test_a_cancelled_custom_piece_goes_back_into_the_shop(): void
    {
        $this->artist->forceFill(['accepts_commissions' => true])->save();
        $this->actingAs($this->buyer)->post("/artists/{$this->artist->slug}/custom", ['brief' => 'A small portrait of my grandmother from an old photograph.', 'budget' => 6000])->assertSessionHasNoErrors();
        $request = CommissionRequest::sole();
        $this->actingAs($this->artist->user)->post("/artist/commissions/{$request->id}/quote", ['price' => 6000, 'days' => 10])->assertSessionHasNoErrors();
        $this->travel(8)->days(); // the price runs out
        $this->actingAs($this->buyer)->post("/custom-requests/{$request->id}/accept")->assertSessionHasErrors('request');
        $this->travelBack();

        $request->forceFill(['status' => CommissionRequest::QUOTED, 'quote_expires_at' => now()->addDay()])->save();
        $this->post("/custom-requests/{$request->id}/accept")->assertSessionHasNoErrors();
        $piece = Artwork::factory()->published()->create(['artist_profile_id' => $this->artist->id, 'reserved_for_user_id' => $this->buyer->id]);
        $request->forceFill(['status' => CommissionRequest::READY, 'artwork_id' => $piece->id])->save();

        $this->post("/custom-requests/{$request->id}/cancel")->assertSessionHasNoErrors();
        $this->assertNull($piece->fresh()->reserved_for_user_id);
        $this->assertSame(CommissionRequest::CANCELLED, $request->fresh()->status);
        Notification::assertSentTo($this->artist->user, CommissionUpdate::class, fn ($n) => $n->event === CommissionUpdate::CANCELLED);
    }
}
