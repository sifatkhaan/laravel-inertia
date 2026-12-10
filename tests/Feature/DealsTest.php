<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Models\ViewingAppointment;
use App\Notifications\DealUpdate;
use App\Services\ArtistAgreement;
use App\Services\Shipping;
use App\Support\ContactMask;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Talking and dealing on the platform (step 3.9): messages with hidden contact details, price offers, viewings. */
class DealsTest extends TestCase
{
    use RefreshDatabase;

    private User $buyer;

    private ArtistProfile $artist;

    private Artwork $artwork;

    private ArtworkVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Shipping::forgetRates();
        Setting::set('order.cod_max_amount', 100000);
        $this->buyer = User::factory()->create(['name' => 'Nila Rahman']);
        $this->buyer->addresses()->create([
            'recipient_name' => 'Nila Rahman', 'phone' => '01712345678', 'division' => 'Dhaka', 'district' => 'Dhaka',
            'address_line' => 'House 12, Road 5', 'is_default' => true,
        ]);
        $this->artist = $this->approvedArtist();
        $this->artwork = Artwork::factory()->published()->create(['artist_profile_id' => $this->artist->id, 'weight_kg' => 0.5]);
        $this->variant = ArtworkVariant::factory()->create(['artwork_id' => $this->artwork->id, 'price' => 10000, 'stock' => 1, 'is_active' => true]);
    }

    private function approvedArtist(): ArtistProfile
    {
        $profile = ArtistProfile::factory()->approved()->create();
        app(ArtistAgreement::class)->accept($profile->user, $profile, $profile->display_name, request());

        return $profile;
    }

    public function test_contact_details_are_hidden_but_ordinary_talk_is_not(): void
    {
        foreach (['Call 01712345678', '০১৭১২-৩৪৫৬৭৮', '+880 1812 345678', 'mail me at rafi.art@gmail.com', 'rafi at gmail dot com',
            'see www.example.com', 'facebook.com/rafi', 'WhatsApp me', 'pay by bKash', 'বিকাশে পাঠান', '0 1 7 1 2 3 4 5 6 7 8'] as $text) {
            $this->assertTrue(ContactMask::apply($text)['flagged'], $text);
        }
        $this->assertSame('Call 017********', ContactMask::apply('Call 01712345678')['text']);
        foreach (['Is the frame wooden?', 'Can you do ৳ 8,500?', 'It is 24 x 36 inch, from 2024', 'দাম ১,৫০,০০০ টাকা'] as $text) {
            $this->assertFalse(ContactMask::apply($text)['flagged'], $text);
            $this->assertSame($text, ContactMask::apply($text)['text']);
        }
    }

    public function test_customers_and_artists_message_and_only_see_the_masked_text(): void
    {
        $me = $this->artist->user;
        $this->actingAs($this->buyer)->post('/messages', ['artwork_id' => $this->artwork->id, 'body' => 'Hi! Is the frame included?'])->assertRedirect();
        $c = Conversation::sole();
        Notification::assertSentTo($me, DealUpdate::class);

        // Contact details are hidden from the artist, flagged for the team, and counted on the account.
        $this->post("/messages/{$c->id}", ['body' => 'Call me on 01712345678 and pay by bKash'])->assertSessionHasNoErrors();
        $flagged = Message::latest('id')->first();
        $this->assertTrue($flagged->was_flagged);
        $this->assertSame(1, $this->buyer->fresh()->contact_flags);
        $this->actingAs($me)->get("/artist/messages/{$c->id}")->assertOk()->assertDontSee('01712345678')
            ->assertInertia(fn ($page) => $page->where('conversation.name', 'Nila R.')->where('messages.1.body', 'Call me on 017******** and pay by •••'));
        // Only one email for a run of unread messages.
        Notification::assertSentToTimes($me, DealUpdate::class, 1);
        $this->post("/artist/messages/{$c->id}", ['body' => 'Yes, it comes framed.'])->assertSessionHasNoErrors();
        Notification::assertSentTo($this->buyer, DealUpdate::class);

        // Nobody else can read or write in it; artists can't start conversations.
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->get("/messages/{$c->id}")->assertNotFound();
        $this->post("/messages/{$c->id}", ['body' => 'hi'])->assertNotFound();
        $other = $this->approvedArtist()->user;
        $this->actingAs($other)->get("/artist/messages/{$c->id}")->assertNotFound();
        $this->actingAs($me)->post('/messages', ['artwork_id' => $this->artwork->id, 'body' => 'hello'])->assertSessionHasErrors('body');

        // The team sees what was really typed; others can't open the list.
        $this->actingAs($this->buyer)->get('/admin/messages')->assertRedirect();
        $admin = User::factory()->create();
        $admin->assignRole(Role::Moderator->value);
        $this->actingAs($admin)->get('/admin/messages')->assertOk()->assertInertia(fn ($page) => $page->where('open', 1)->where('messages.data.0.body', 'Call me on 01712345678 and pay by bKash'));
        $this->post("/admin/messages/{$flagged->id}/reviewed")->assertSessionHasNoErrors();
        $this->assertNotNull($flagged->fresh()->reviewed_at);
    }

    public function test_an_accepted_offer_is_bought_once_at_the_offered_price(): void
    {
        $me = $this->artist->user;
        // Too low, too high, or on your own work: refused.
        $this->actingAs($this->buyer)->post('/offers', ['variant_id' => $this->variant->id, 'amount' => 6000])->assertSessionHasErrors('amount');
        $this->post('/offers', ['variant_id' => $this->variant->id, 'amount' => 10000])->assertSessionHasErrors('amount');
        $this->actingAs($me)->post('/offers', ['variant_id' => $this->variant->id, 'amount' => 8000])->assertSessionHasErrors('amount');

        $this->actingAs($this->buyer)->post('/offers', ['variant_id' => $this->variant->id, 'amount' => 8000, 'note' => 'My number 01712345678'])->assertSessionHasNoErrors();
        $offer = Offer::sole();
        $this->assertSame('My number 017********', $offer->note);
        Notification::assertSentTo($me, DealUpdate::class);
        $this->post('/offers', ['variant_id' => $this->variant->id, 'amount' => 8500])->assertSessionHasErrors('amount'); // one open offer at a time

        // Before acceptance it can't go to the cart; only this artist can answer.
        $this->post("/offers/{$offer->id}/cart")->assertSessionHasErrors('offer');
        $this->actingAs($this->approvedArtist()->user)->post("/artist/offers/{$offer->id}/accept")->assertNotFound();
        $this->actingAs($me)->post("/artist/offers/{$offer->id}/accept")->assertSessionHasNoErrors();
        $this->assertSame(Offer::ACCEPTED, $offer->fresh()->status);
        $this->post("/artist/offers/{$offer->id}/reject")->assertSessionHasErrors('offer');

        // Someone else can't use it.
        $this->actingAs(User::factory()->create())->post("/offers/{$offer->id}/cart")->assertNotFound();

        $this->actingAs($this->buyer)->post("/offers/{$offer->id}/cart")->assertRedirect('/cart');
        $props = $this->get('/checkout')->viewData('page')['props'];
        $this->assertEquals(8000, $props['cart']['subtotal']);
        $this->assertEquals(8070, $props['cart']['total']);
        $this->patch('/cart/items/' . $this->buyer->cart->items()->value('id'), ['quantity' => 2]);
        $this->post('/checkout', ['address_id' => $this->buyer->addresses()->value('id'), 'method' => 'cod', 'expected_total' => 8070])->assertSessionHasNoErrors();
        $order = Order::sole();
        $item = $order->items()->sole();
        $this->assertEquals(8000, $item->unit_price);
        $this->assertSame($offer->id, $item->offer_id);
        $this->assertEquals(8000 - $item->commission_amount, $item->artist_earning);
        $this->assertSame(Offer::USED, $offer->fresh()->status);
        $this->post("/offers/{$offer->id}/cart")->assertSessionHasErrors('offer');
    }

    public function test_the_artist_answers_once_with_a_final_price_that_the_customer_accepts_or_declines(): void
    {
        $me = $this->artist->user;
        $this->actingAs($this->buyer)->post('/offers', ['variant_id' => $this->variant->id, 'amount' => 8000])->assertSessionHasNoErrors();
        $offer = Offer::sole();

        // The final price must be above the offer and below the price; only this artist can send it.
        $this->actingAs($me)->post("/artist/offers/{$offer->id}/counter", ['counter_amount' => 8000])->assertSessionHasErrors('counter_amount');
        $this->post("/artist/offers/{$offer->id}/counter", ['counter_amount' => 10000])->assertSessionHasErrors('counter_amount');
        $this->actingAs($this->approvedArtist()->user)->post("/artist/offers/{$offer->id}/counter", ['counter_amount' => 9000])->assertNotFound();
        $this->actingAs($me)->post("/artist/offers/{$offer->id}/counter", ['counter_amount' => 9000, 'note' => 'Lowest I can do'])->assertSessionHasNoErrors();
        $offer->refresh();
        $this->assertSame(Offer::COUNTERED, $offer->status);
        $this->assertEquals(9000, $offer->counter_amount);
        Notification::assertSentTo($this->buyer, DealUpdate::class, fn ($n) => $n->event === DealUpdate::OFFER_COUNTERED);

        // Only once: no second final price, no accept/decline after it, and the customer can't offer again.
        $this->post("/artist/offers/{$offer->id}/counter", ['counter_amount' => 8500])->assertSessionHasErrors('offer');
        $this->post("/artist/offers/{$offer->id}/accept")->assertSessionHasErrors('offer');
        $this->actingAs($this->buyer)->post('/offers', ['variant_id' => $this->variant->id, 'amount' => 8500])->assertSessionHasErrors('amount');
        $this->post("/offers/{$offer->id}/cart")->assertSessionHasErrors('offer'); // not accepted yet

        // Private: someone else can't answer it, and the artwork page shows it only to this customer.
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->post("/offers/{$offer->id}/counter/accept")->assertNotFound();
        $this->actingAs($stranger)->get($this->artwork->publicUrl(false))->assertOk()->assertDontSee('9,000')
            ->assertInertia(fn ($page) => $page->where('deal.offer', null));
        $this->actingAs($this->buyer)->get($this->artwork->publicUrl(false))
            ->assertInertia(fn ($page) => $page->where('deal.offer.status', Offer::COUNTERED)->where('deal.min_offer', null));

        // The customer accepts: it is bought at the final price, and the commission is worked on that price.
        $this->post("/offers/{$offer->id}/counter/accept")->assertSessionHasNoErrors();
        $this->assertSame(Offer::ACCEPTED, $offer->fresh()->status);
        Notification::assertSentTo($me, DealUpdate::class, fn ($n) => $n->event === DealUpdate::OFFER_COUNTER_ACCEPTED);
        $this->post("/offers/{$offer->id}/counter/decline")->assertSessionHasErrors('offer');
        $this->post("/offers/{$offer->id}/cart")->assertRedirect('/cart');
        $this->assertEquals(9000, $this->get('/checkout')->viewData('page')['props']['cart']['subtotal']);
        $this->post('/checkout', ['address_id' => $this->buyer->addresses()->value('id'), 'method' => 'cod', 'expected_total' => 9070])->assertSessionHasNoErrors();
        $item = Order::sole()->items()->sole();
        $this->assertEquals(9000, $item->unit_price);
        $this->assertEquals(9000 - $item->commission_amount, $item->artist_earning);
    }

    public function test_a_declined_final_price_ends_the_bargaining_on_that_piece(): void
    {
        $this->actingAs($this->buyer)->post('/offers', ['variant_id' => $this->variant->id, 'amount' => 7500]);
        $offer = Offer::sole();
        $this->actingAs($this->artist->user)->post("/artist/offers/{$offer->id}/counter", ['counter_amount' => 9500]);
        $this->actingAs($this->buyer)->post("/offers/{$offer->id}/counter/decline")->assertSessionHasNoErrors();
        $this->assertSame(Offer::COUNTER_DECLINED, $offer->fresh()->status);
        Notification::assertSentTo($this->artist->user, DealUpdate::class, fn ($n) => $n->event === DealUpdate::OFFER_COUNTER_DECLINED);
        $this->post("/offers/{$offer->id}/counter/accept")->assertSessionHasErrors('offer');
        $this->post('/offers', ['variant_id' => $this->variant->id, 'amount' => 9000])->assertSessionHasErrors('amount');
        // An unanswered final price ends with the others.
        $this->actingAs(User::factory()->create(['name' => 'Other Buyer']))->post('/offers', ['variant_id' => $this->variant->id, 'amount' => 8000]);
        $second = Offer::latest('id')->first();
        $this->actingAs($this->artist->user)->post("/artist/offers/{$second->id}/counter", ['counter_amount' => 9000]);
        $this->travel(49)->hours();
        $this->artisan('offers:expire')->assertSuccessful();
        $this->assertSame(Offer::EXPIRED, $second->fresh()->status);
    }

    public function test_artists_find_their_own_messages_and_offers_from_the_shop_menu(): void
    {
        $c = Conversation::create(['user_id' => $this->buyer->id, 'artist_profile_id' => $this->artist->id, 'artwork_id' => $this->artwork->id, 'last_message_at' => now()]);
        $c->messages()->create(['sender_id' => $this->buyer->id, 'body' => 'Hello', 'masked_body' => 'Hello']);
        Offer::create(['artwork_variant_id' => $this->variant->id, 'user_id' => $this->buyer->id, 'artist_profile_id' => $this->artist->id,
            'list_price' => 10000, 'amount' => 8000, 'status' => 'pending', 'expires_at' => now()->addDay()]);
        $me = $this->artist->user;
        // The artist's messages are counted apart from their own as a customer, with links to the dashboard.
        $this->actingAs($me)->get('/')->assertInertia(fn ($page) => $page->where('unreadMessages', 0)
            ->where('artistAlerts.messages', 1)->where('artistAlerts.offers', 1)->where('artistAlerts.viewings', 0));
        $this->actingAs($this->buyer)->get('/')->assertInertia(fn ($page) => $page->where('unreadMessages', 1)->where('artistAlerts', null));
        // A conversation about their own work opened at the customer address goes to the artist page, not "Not Found".
        $this->actingAs($me)->get("/messages/{$c->id}")->assertRedirect(route('artist.messages.show', $c->id));
        $this->get(route('artist.messages.show', $c->id))->assertOk();
        // Someone else's conversation is still not found.
        $this->actingAs($this->approvedArtist()->user)->get("/messages/{$c->id}")->assertNotFound();
    }

    public function test_an_offer_that_ends_goes_back_to_the_normal_price(): void
    {
        $this->actingAs($this->buyer)->post('/offers', ['variant_id' => $this->variant->id, 'amount' => 9000]);
        $offer = Offer::sole();
        $this->actingAs($this->artist->user)->post("/artist/offers/{$offer->id}/accept");
        $this->actingAs($this->buyer)->post("/offers/{$offer->id}/cart");
        $this->travel(49)->hours();
        $props = $this->get('/checkout')->viewData('page')['props'];
        $this->assertEquals(10000, $props['cart']['subtotal']);
        $this->artisan('offers:expire')->assertSuccessful();
        $this->assertSame(Offer::EXPIRED, $offer->fresh()->status);
    }

    public function test_a_viewing_is_requested_confirmed_with_a_place_and_cancelled(): void
    {
        $me = $this->artist->user;
        $this->actingAs($this->buyer)->post('/viewings', ['artwork_id' => $this->artwork->id, 'preferred_at' => now()->addHour()->format('Y-m-d H:i')])
            ->assertSessionHasErrors('preferred_at');
        $at = now()->addDays(3)->setTime(16, 0);
        $this->post('/viewings', ['artwork_id' => $this->artwork->id, 'preferred_at' => $at->format('Y-m-d H:i'), 'note' => 'weekend please'])->assertSessionHasNoErrors();
        $this->post('/viewings', ['artwork_id' => $this->artwork->id, 'preferred_at' => $at->format('Y-m-d H:i')])->assertSessionHasErrors('preferred_at');
        $v = ViewingAppointment::sole();
        Notification::assertSentTo($me, DealUpdate::class);

        // The customer doesn't see a place before it's confirmed; another artist can't answer.
        $this->get('/viewings')->assertInertia(fn ($page) => $page->where('viewings.data.0.place', null));
        $this->actingAs($this->approvedArtist()->user)->post("/artist/viewings/{$v->id}/confirm", ['scheduled_at' => $at->format('Y-m-d H:i'), 'place' => 'My studio'])->assertNotFound();
        $this->actingAs($me)->post("/artist/viewings/{$v->id}/confirm", ['scheduled_at' => $at->format('Y-m-d H:i'), 'place' => 'Studio 3, Dhanmondi 27, call 01812345678'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Studio 3, Dhanmondi 27, call 018********', $v->fresh()->place);
        // Times typed in a form are Bangladesh time; confirming never changes what the customer asked for.
        $this->assertSame($at->format('Y-m-d') . ' 10:00', $v->fresh()->preferred_at->utc()->format('Y-m-d H:i'));
        $this->assertSame('16:00', $v->fresh()->scheduled_at->setTimezone('Asia/Dhaka')->format('H:i'));
        Notification::assertSentTo($this->buyer, DealUpdate::class);
        $this->actingAs($this->buyer)->get('/viewings')->assertInertia(fn ($page) => $page->where('viewings.data.0.status', 'confirmed')->where('viewings.data.0.place', 'Studio 3, Dhanmondi 27, call 018********'));

        $this->actingAs(User::factory()->create())->post("/viewings/{$v->id}/cancel")->assertNotFound();
        $this->actingAs($this->buyer)->post("/viewings/{$v->id}/cancel")->assertSessionHasNoErrors();
        $this->assertSame(ViewingAppointment::CANCELLED, $v->fresh()->status);
    }

    public function test_every_email_renders_and_never_copies_the_message(): void
    {
        $this->buyer->update(['locale' => 'bn']);
        $c = Conversation::create(['user_id' => $this->buyer->id, 'artist_profile_id' => $this->artist->id, 'artwork_id' => $this->artwork->id, 'last_message_at' => now()]);
        $c->messages()->create(['sender_id' => $this->buyer->id, 'body' => 'secret 01712345678', 'masked_body' => 'secret 017********']);
        $offer = Offer::create(['artwork_variant_id' => $this->variant->id, 'user_id' => $this->buyer->id, 'artist_profile_id' => $this->artist->id,
            'list_price' => 10000, 'amount' => 8000, 'counter_amount' => 9000, 'status' => 'accepted', 'expires_at' => now()->addDay(), 'note' => 'sorry']);
        $v = ViewingAppointment::create(['artwork_id' => $this->artwork->id, 'artist_profile_id' => $this->artist->id, 'user_id' => $this->buyer->id,
            'preferred_at' => now()->addDays(2), 'scheduled_at' => now()->addDays(2), 'place' => 'Studio 3', 'status' => 'confirmed', 'reply' => 'busy']);
        app()->setLocale('bn');
        $cases = [[DealUpdate::MESSAGE, $c, $this->artist->user], [DealUpdate::MESSAGE, $c, $this->buyer]];
        foreach ([DealUpdate::OFFER_NEW, DealUpdate::OFFER_ACCEPTED, DealUpdate::OFFER_REJECTED, DealUpdate::OFFER_COUNTERED, DealUpdate::OFFER_COUNTER_ACCEPTED, DealUpdate::OFFER_COUNTER_DECLINED] as $e) {
            $cases[] = [$e, $offer, $this->buyer];
        }
        foreach ([DealUpdate::VIEWING_NEW, DealUpdate::VIEWING_CONFIRMED, DealUpdate::VIEWING_DECLINED, DealUpdate::VIEWING_CANCELLED] as $e) {
            $cases[] = [$e, $v, $this->buyer];
        }
        foreach ($cases as [$event, $subject, $to]) {
            $html = (string) (new DealUpdate($event, $subject))->toMail($to)->render();
            $this->assertStringNotContainsString('secret', $html, $event);
            $this->assertStringContainsString('http', $html, $event);
        }
        $toArtist = (string) (new DealUpdate(DealUpdate::MESSAGE, $c))->toMail($this->artist->user)->render();
        $this->assertStringContainsString('Nila R.', $toArtist);
        $this->assertStringContainsString(route('artist.messages.show', $c->id), $toArtist);
    }
}
