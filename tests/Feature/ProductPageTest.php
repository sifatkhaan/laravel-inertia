<?php

namespace Tests\Feature;

use App\Enums\ArtistStatus;
use App\Enums\ArtworkStatus;
use App\Http\Controllers\ArtworkController;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\Category;
use App\Models\Review;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The product page (step 2.7). */
class ProductPageTest extends TestCase
{
    use RefreshDatabase;

    private function artwork(ArtistProfile $artist, string $title, array $attrs = []): Artwork
    {
        $artwork = Artwork::factory()->published()->create(['title' => $title, 'artist_profile_id' => $artist->id] + $attrs);
        ArtworkVariant::factory()->create(['artwork_id' => $artwork->id, 'price' => 5000, 'stock' => 1, 'is_active' => true]);

        return $artwork;
    }

    public function test_only_published_work_by_approved_artists_opens(): void
    {
        $artist = ArtistProfile::factory()->approved()->create();
        $draft = $this->artwork($artist, 'Draft', ['status' => ArtworkStatus::Draft, 'published_at' => null]);
        $waiting = $this->artwork($artist, 'Waiting', ['status' => ArtworkStatus::PendingReview, 'published_at' => null]);
        $live = $this->artwork($artist, 'Live');

        $this->get("/items/{$draft->id}")->assertNotFound();
        $this->get("/items/{$waiting->id}")->assertNotFound();
        $this->get("/items/{$live->id}")->assertOk();

        $artist->forceFill(['status' => ArtistStatus::Suspended])->save();
        $this->get("/items/{$live->id}")->assertNotFound();
    }

    public function test_the_page_has_details_the_artist_card_more_by_the_artist_and_similar_work(): void
    {
        $paintings = Category::create(['name' => 'Paintings', 'slug' => 'paintings']);
        $rivers = Category::create(['name' => 'Rivers', 'slug' => 'rivers', 'parent_id' => $paintings->id]);
        $folk = Tag::where('slug', 'folk')->firstOrFail();
        $nila = ArtistProfile::factory()->approved()->create(['display_name' => 'Nila Rahman', 'slug' => 'nila-rahman', 'district' => 'Sylhet']);
        $rafi = ArtistProfile::factory()->approved()->create(['display_name' => 'Rafi Ahmed', 'slug' => 'rafi-ahmed']);

        $main = $this->artwork($nila, 'Boat song', ['category_id' => $rivers->id, 'story' => 'Painted on the Surma at dawn.', 'year_created' => 2024, 'is_framed' => true]);
        $main->tags()->attach($folk);
        $this->artwork($nila, 'Second by Nila');
        $this->artwork($nila, 'Hidden draft', ['status' => ArtworkStatus::Draft, 'published_at' => null]);
        $alike = $this->artwork($rafi, 'River by Rafi', ['category_id' => $rivers->id]);
        $alike->tags()->attach($folk);
        $this->artwork($rafi, 'Sculpture by Rafi', ['kind' => 'sculpture', 'category_id' => Category::create(['name' => 'Other', 'slug' => 'other'])->id]);

        $this->get("/items/{$main->id}")->assertOk()->assertInertia(fn ($page) => $page->component('ItemShow')
            ->where('item.title', 'Boat song')
            ->where('item.story', 'Painted on the Surma at dawn.')
            ->where('item.year_created', 2024)
            ->where('item.is_framed', true)
            ->where('item.styles.0.slug', 'folk')
            ->where('item.category.parent.id', $paintings->id)
            ->where('artistCard.name', 'Nila Rahman')
            ->where('artistCard.artworks', 2) // the draft doesn't count
            ->where('artistCard.following', false)
            ->has('moreByArtist', 1)->where('moreByArtist.0.title', 'Second by Nila')
            ->where('similar.0.title', 'River by Rafi') // same collection and style first
            ->where('delivery', ArtworkController::DELIVERY_DAYS));
    }

    public function test_follow_state_shows_and_own_work_says_so(): void
    {
        $artist = ArtistProfile::factory()->approved()->create(['slug' => 'nila-rahman']);
        $artwork = $this->artwork($artist, 'Boat song');
        $fan = User::factory()->customer()->create();

        $this->actingAs($fan)->post('/artists/nila-rahman/follow')->assertRedirect();
        $this->get("/items/{$artwork->id}")->assertInertia(fn ($page) => $page->where('artistCard.following', true)->where('artistCard.followers', 1)->where('artistCard.is_self', false));
        $this->actingAs($artist->user)->get("/items/{$artwork->id}")->assertInertia(fn ($page) => $page->where('artistCard.is_self', true));
    }

    public function test_only_published_reviews_show_with_a_short_name(): void
    {
        $artwork = $this->artwork(ArtistProfile::factory()->approved()->create(), 'Boat song');
        $buyer = User::factory()->create(['name' => 'Farhana Akter Chowdhury']);
        DB::table('reviews')->insert([
            ['artwork_id' => $artwork->id, 'user_id' => $buyer->id, 'rating' => 5, 'title' => 'Beautiful', 'body' => 'Even better in person.', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()],
            ['artwork_id' => $artwork->id, 'user_id' => $buyer->id, 'rating' => 1, 'title' => 'Spam', 'body' => 'Buy cheap pills', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->get("/items/{$artwork->id}")->assertInertia(fn ($page) => $page->has('reviews', 1)
            ->where('reviews.0.name', 'Farhana C.')->where('reviews.0.title', 'Beautiful')->missing('reviews.0.user_id'))
            ->assertDontSee('Farhana Akter Chowdhury')->assertDontSee($buyer->email);
        $this->assertSame('Rafi', ArtworkController::shortName('Rafi'));
        $this->assertSame('Nila R.', ArtworkController::shortName('  Nila   Rahman '));
        $this->assertSame(__('A buyer'), ArtworkController::shortName(null));
        $this->assertSame(1, Review::where('status', 'pending')->count());
    }

    public function test_views_count_once_per_visit_and_not_for_the_artist(): void
    {
        $artist = ArtistProfile::factory()->approved()->create();
        $artwork = $this->artwork($artist, 'Boat song');
        $updated = $artwork->fresh()->updated_at;

        $this->get("/items/{$artwork->id}");
        $this->get("/items/{$artwork->id}");
        $this->assertSame(1, $artwork->fresh()->views_count);

        $this->actingAs($artist->user)->withSession([])->get("/items/{$artwork->id}");
        $this->assertSame(1, $artwork->fresh()->views_count);
        $this->assertEquals($updated, $artwork->fresh()->updated_at); // only the counter changes
    }
}
