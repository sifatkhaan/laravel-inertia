<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\ArtworkQuestion;
use App\Models\ArtworkVariant;
use App\Models\Order;
use App\Models\Review;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use App\Notifications\FeedbackUpdate;
use App\Services\ArtistAgreement;
use App\Services\Shipping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Reviews from buyers who received the work, and questions about an artwork (step 5.1). */
class FeedbackTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $buyer;

    private ArtistProfile $artist;

    private Artwork $artwork;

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
        $this->artwork = Artwork::factory()->published()->create(['artist_profile_id' => $this->artist->id, 'weight_kg' => 0.5]);
        $this->variant = ArtworkVariant::factory()->create(['artwork_id' => $this->artwork->id, 'price' => 2000, 'stock' => 1, 'is_active' => true]);
    }

    private function asAdmin(?User $user = null): static
    {
        return $this->actingAs($user ?? $this->admin)->withSession(['auth.password_confirmed_at' => now()->unix()]);
    }

    /** One piece bought cash on delivery and sent; delivered if asked. */
    private function parcel(bool $delivered = true): Shipment
    {
        $this->actingAs($this->buyer)->post('/cart/items', ['variant_id' => $this->variant->id])->assertSessionHasNoErrors();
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

    private function writeReview(Shipment $shipment, array $overrides = [])
    {
        $item = $shipment->items()->sole();

        return $this->actingAs($this->buyer)->post("/orders/{$shipment->order->number}/items/{$item->id}/review", $overrides + [
            'rating' => 4, 'title' => 'Lovely colours', 'body' => 'Even better in person. Call me 01712345678 for more.',
            'photos' => [UploadedFile::fake()->image('wall.jpg', 900, 700)],
        ]);
    }

    public function test_only_a_buyer_who_received_it_reviews_once_and_it_shows_after_the_check(): void
    {
        $shipment = $this->parcel(false);
        $this->writeReview($shipment)->assertSessionHasErrors('review'); // not arrived yet
        $this->asAdmin()->post("/admin/orders/{$shipment->order_id}/shipments/{$shipment->id}/delivered")->assertSessionHasNoErrors();

        $this->actingAs($this->buyer)->get("/orders/{$shipment->order->number}")
            ->assertInertia(fn ($page) => $page->where('order.parcels.0.items.0.can_review', true));
        $this->writeReview($shipment, ['rating' => 6])->assertSessionHasErrors('rating');
        $this->writeReview($shipment)->assertSessionHasNoErrors();
        $review = Review::sole();
        $this->assertSame(Review::PENDING, $review->status);
        $this->assertSame((int) $shipment->items()->value('id'), (int) $review->order_item_id);
        $this->assertStringNotContainsString('01712345678', $review->body); // contact details hidden
        $this->assertCount(1, $review->getMedia('photos'));
        Notification::assertSentTo($this->admin, FeedbackUpdate::class, fn ($n) => $n->event === FeedbackUpdate::REVIEW_NEW);

        // Once only; nobody else can review this line.
        $this->writeReview($shipment)->assertSessionHasErrors('review');
        $item = $shipment->items()->sole();
        $this->actingAs(User::factory()->create())->post("/orders/{$shipment->order->number}/items/{$item->id}/review", ['rating' => 1, 'body' => 'Never bought it but hate it'])->assertNotFound();

        // Not shown before the check; the photo only for its writer and the team.
        $photo = $review->photoUrls()[0];
        $this->get($this->artwork->publicUrl(false))->assertInertia(fn ($page) => $page->where('reviews', []));
        auth()->logout();
        $this->get($photo)->assertNotFound();
        $this->actingAs($this->buyer)->get($photo)->assertOk();
        $this->asAdmin()->get($photo)->assertOk();

        // The team shows it: ratings count it, everyone sees it and its photo.
        $this->asAdmin()->get('/admin/feedback')->assertOk()->assertInertia(fn ($page) => $page->where('pending', 1));
        $this->post("/admin/feedback/reviews/{$review->id}/approve")->assertSessionHasNoErrors();
        $this->assertEquals(4, $this->artwork->fresh()->rating_avg);
        $this->assertSame(1, $this->artwork->fresh()->rating_count);
        $this->assertEquals(4, $this->artist->fresh()->rating_avg);
        Notification::assertSentTo($this->buyer, FeedbackUpdate::class, fn ($n) => $n->event === FeedbackUpdate::REVIEW_PUBLISHED);
        Notification::assertSentTo($this->artist->user, FeedbackUpdate::class, fn ($n) => $n->event === FeedbackUpdate::REVIEW_FOR_ARTIST);
        auth()->logout();
        $this->get($this->artwork->publicUrl(false))->assertInertia(fn ($page) => $page->where('reviews.0.name', 'Nila R.')
            ->where('reviews.0.rating', 4)->where('reviews.0.verified', true)->has('reviews.0.photos', 1));
        $this->get($photo)->assertOk();
    }

    public function test_the_artist_replies_and_the_team_can_hide_a_review_with_a_reason(): void
    {
        $this->writeReview($this->parcel());
        $review = Review::sole();
        // No reply before it is shown.
        $this->actingAs($this->artist->user)->post("/artist/reviews/{$review->id}/reply", ['reply' => 'Thank you!'])->assertSessionHasErrors('reply');
        $this->asAdmin()->post("/admin/feedback/reviews/{$review->id}/approve");

        $other = ArtistProfile::factory()->approved()->create();
        $other->user->assignRole(Role::Artist->value);
        app(ArtistAgreement::class)->accept($other->user, $other, $other->display_name, request());
        $this->actingAs($other->user)->post("/artist/reviews/{$review->id}/reply", ['reply' => 'Not mine'])->assertNotFound();
        $this->actingAs($this->artist->user)->get('/artist/feedback')->assertOk()->assertInertia(fn ($page) => $page->has('rows.data', 1));
        $this->post("/artist/reviews/{$review->id}/reply", ['reply' => 'Thank you! Message me on WhatsApp.'])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('WhatsApp', $review->fresh()->artist_reply);
        Notification::assertSentTo($this->buyer, FeedbackUpdate::class, fn ($n) => $n->event === FeedbackUpdate::REVIEW_REPLIED);

        // Hidden with a reason: off the page, out of the rating, and the buyer is told why.
        $this->asAdmin()->post("/admin/feedback/reviews/{$review->id}/hide", ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post("/admin/feedback/reviews/{$review->id}/hide", ['reason' => 'Advertising another shop'])->assertSessionHasNoErrors();
        $this->assertSame(Review::HIDDEN, $review->fresh()->status);
        $this->assertSame(0, $this->artwork->fresh()->rating_count);
        $this->assertEquals(0, $this->artist->fresh()->rating_avg);
        Notification::assertSentTo($this->buyer, FeedbackUpdate::class, fn ($n) => $n->event === FeedbackUpdate::REVIEW_HIDDEN);
        $this->get($this->artwork->publicUrl(false))->assertInertia(fn ($page) => $page->where('reviews', []));

        // Customers and artists can't moderate.
        $this->actingAs($this->buyer)->get('/admin/feedback')->assertRedirect();
        $this->actingAs($this->artist->user)->post("/admin/feedback/reviews/{$review->id}/approve")->assertRedirect();
        $this->assertSame(Review::HIDDEN, $review->fresh()->status);
    }

    public function test_a_returned_artwork_cant_be_reviewed(): void
    {
        $shipment = $this->parcel();
        $item = $shipment->items()->sole();
        $this->actingAs($this->buyer)->post("/orders/{$shipment->order->number}/items/{$item->id}/return", [
            'reason' => 'damaged', 'details' => 'The glass is cracked across the corner.',
            'refund_to_type' => 'bkash', 'refund_to_number' => '01911223344',
            'photos' => [UploadedFile::fake()->image('crack.jpg', 800, 600)],
        ])->assertSessionHasNoErrors();
        $this->writeReview($shipment)->assertSessionHasErrors('review');
        $this->assertSame(0, Review::count());
    }

    public function test_questions_show_once_the_artist_answers(): void
    {
        $url = "/artworks/{$this->artwork->id}/questions";
        $this->post($url, ['question' => 'Is the frame included in the price?'])->assertRedirect('/login');
        $this->actingAs($this->artist->user)->post($url, ['question' => 'Asking about my own work here'])->assertSessionHasErrors('question');

        $this->actingAs($this->buyer)->post($url, ['question' => 'short'])->assertSessionHasErrors('question');
        $this->post($url, ['question' => 'Is it signed? My number is 01712345678'])->assertSessionHasNoErrors();
        $q = ArtworkQuestion::sole();
        $this->assertSame(ArtworkQuestion::PENDING, $q->status);
        $this->assertStringNotContainsString('01712345678', $q->question);
        Notification::assertSentTo($this->artist->user, FeedbackUpdate::class, fn ($n) => $n->event === FeedbackUpdate::QUESTION_NEW);
        // Waiting: only the asker sees it; two waiting at most.
        $this->get($this->artwork->publicUrl(false))->assertInertia(fn ($page) => $page->has('questions.mine', 1)->where('questions.answered', []));
        $this->post($url, ['question' => 'And what paper is it painted on?'])->assertSessionHasNoErrors();
        $this->post($url, ['question' => 'One more question about the colours'])->assertSessionHasErrors('question');
        $this->actingAs(User::factory()->create())->get($this->artwork->publicUrl(false))->assertInertia(fn ($page) => $page->where('questions.mine', []));
        $this->actingAs($this->artist->user)->get('/')->assertInertia(fn ($page) => $page->where('artistAlerts.questions', 2));

        // Only this artist answers; then it shows for everyone.
        $other = ArtistProfile::factory()->approved()->create();
        $other->user->assignRole(Role::Artist->value);
        app(ArtistAgreement::class)->accept($other->user, $other, $other->display_name, request());
        $this->actingAs($other->user)->post("/artist/questions/{$q->id}/answer", ['answer' => 'Yes'])->assertNotFound();
        $this->actingAs($this->artist->user)->post("/artist/questions/{$q->id}/answer", ['answer' => 'Yes, signed on the back.'])->assertSessionHasNoErrors();
        Notification::assertSentTo($this->buyer, FeedbackUpdate::class, fn ($n) => $n->event === FeedbackUpdate::QUESTION_ANSWERED);
        auth()->logout();
        $this->get($this->artwork->publicUrl(false))->assertInertia(fn ($page) => $page->has('questions.answered', 1)
            ->where('questions.answered.0.answer', 'Yes, signed on the back.')->where('questions.answered.0.name', 'Nila R.'));

        // The artist sets aside the other one; the team hides the answered one.
        $second = ArtworkQuestion::where('status', ArtworkQuestion::PENDING)->sole();
        $this->actingAs($this->artist->user)->post("/artist/questions/{$second->id}/set-aside")->assertSessionHasNoErrors();
        $this->assertSame(ArtworkQuestion::HIDDEN, $second->fresh()->status);
        $this->asAdmin()->post("/admin/feedback/questions/{$q->id}/hide", ['reason' => 'Not about the artwork'])->assertSessionHasNoErrors();
        $this->get($this->artwork->publicUrl(false))->assertInertia(fn ($page) => $page->where('questions.answered', []));
    }

    public function test_every_email_renders_without_copying_what_was_written(): void
    {
        $this->writeReview($this->parcel());
        $review = Review::sole();
        $review->forceFill(['hidden_reason' => 'Advertising'])->save();
        $q = ArtworkQuestion::forceCreate(['artwork_id' => $this->artwork->id, 'user_id' => $this->buyer->id, 'question' => 'secret question', 'status' => 'pending']);
        app()->setLocale('bn');
        foreach ([FeedbackUpdate::REVIEW_NEW, FeedbackUpdate::REVIEW_PUBLISHED, FeedbackUpdate::REVIEW_HIDDEN, FeedbackUpdate::REVIEW_FOR_ARTIST, FeedbackUpdate::REVIEW_REPLIED] as $e) {
            $html = (string) (new FeedbackUpdate($e, $review))->toMail($this->buyer)->render();
            $this->assertStringNotContainsString('Even better', $html, $e);
        }
        foreach ([FeedbackUpdate::QUESTION_NEW, FeedbackUpdate::QUESTION_ANSWERED] as $e) {
            $html = (string) (new FeedbackUpdate($e, $q))->toMail($this->buyer)->render();
            $this->assertStringNotContainsString('secret', $html, $e);
            $this->assertStringContainsString('http', $html, $e);
        }
    }
}
