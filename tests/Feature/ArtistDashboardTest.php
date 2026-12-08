<?php

namespace Tests\Feature;

use App\Enums\ArtistStatus;
use App\Enums\Role;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Artist panel and the public artist page (step 1.6). */
class ArtistDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function artist(ArtistStatus $status = ArtistStatus::Approved, array $attributes = []): ArtistProfile
    {
        $profile = ArtistProfile::factory()->approved()->create($attributes);
        $profile->forceFill(['status' => $status])->save();

        return $profile;
    }

    public function test_only_approved_artists_open_the_dashboard()
    {
        $this->get('/artist')->assertRedirect('/login');

        $this->actingAs(User::factory()->customer()->create())->get('/artist')->assertRedirect(route('artist.join'));

        foreach ([ArtistStatus::Draft, ArtistStatus::PendingReview, ArtistStatus::Rejected, ArtistStatus::Suspended] as $status) {
            $profile = $this->artist($status);
            $this->actingAs($profile->user)->get('/artist')->assertRedirect(route('artist.apply.status'));
        }

        // Approved, but the artist role was taken away: no entry either.
        $profile = $this->artist();
        $profile->user->removeRole(Role::Artist->value);
        $this->actingAs($profile->user)->get('/artist')->assertRedirect(route('artist.apply.status'));

        $profile->user->assignRole(Role::Artist->value);
        $this->actingAs($profile->user)->get('/artist')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('ArtistPanel/Dashboard')
                ->where('artist.slug', $profile->slug)
                ->where('commission.rate', 15)
                ->where('commission.keep', 85));
    }

    public function test_dashboard_shows_payout_details_masked_only()
    {
        $profile = $this->artist();
        $profile->payoutMethods()->create(['type' => 'bkash', 'account_name' => 'Nila', 'account_number' => '01712345678', 'is_default' => true]);

        $response = $this->actingAs($profile->user)->get('/artist')->assertOk();
        $response->assertInertia(fn (Assert $page) => $page->where('payout.type', 'bkash')->where('payout.verified', false));
        $this->assertStringNotContainsString('01712345678', $response->getContent());
        $this->assertStringNotContainsString('12345678', $response->getContent());
    }

    public function test_an_approved_artist_resuming_the_application_goes_to_the_dashboard()
    {
        $profile = $this->artist();
        $this->actingAs($profile->user)->get('/artist/apply')->assertRedirect(route('artist.dashboard'));
    }

    public function test_public_page_shows_only_approved_artists_and_no_private_details()
    {
        $profile = $this->artist(attributes: ['website' => 'https://example.com']);
        $profile->user->forceFill(['phone' => '01811111111'])->save();
        Artwork::factory()->published()->count(2)->create(['artist_profile_id' => $profile->id]);
        Artwork::factory()->create(['artist_profile_id' => $profile->id]); // a draft stays hidden

        $response = $this->get('/artists/' . $profile->slug)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Artist/Show')
                ->where('artist.name', $profile->display_name)
                ->where('artist.artworks', 2)
                ->missing('artist.website')
                ->missing('artist.social_links')
                ->has('artworks.data', 2)
                ->where('following', false)
                ->where('isOwn', false));
        $this->assertStringNotContainsString($profile->user->email, $response->getContent());
        $this->assertStringNotContainsString('01811111111', $response->getContent());

        foreach ([ArtistStatus::Draft, ArtistStatus::PendingReview, ArtistStatus::Rejected, ArtistStatus::Suspended] as $status) {
            $this->get('/artists/' . $this->artist($status)->slug)->assertNotFound();
        }
        $this->get('/artists/nobody-here')->assertNotFound();
        $this->get('/artists/join')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Artist/Join'));
    }

    public function test_no_contact_links_on_the_public_page()
    {
        $profile = $this->artist(attributes: ['website' => 'https://nila.example']);
        $profile->forceFill(['social_links' => ['facebook' => 'https://facebook.com/nila']])->save();

        $response = $this->get('/artists/' . $profile->slug)->assertOk();
        // Buyers reach artists only through the platform (plan 14.2).
        $this->assertStringNotContainsString('nila.example', $response->getContent());
        $this->assertStringNotContainsString('facebook.com/nila', $response->getContent());
    }

    public function test_reserved_words_never_become_an_artist_address()
    {
        $this->assertSame('join-artist', ArtistProfile::uniqueSlug('Join'));
        $this->assertSame('nila-rahman', ArtistProfile::uniqueSlug('Nila Rahman'));
    }

    public function test_following_counts_each_person_once()
    {
        $profile = $this->artist();
        $fan = User::factory()->customer()->create();

        $this->post('/artists/' . $profile->slug . '/follow')->assertRedirect('/login');

        $this->actingAs($fan);
        $this->post('/artists/' . $profile->slug . '/follow')->assertRedirect();
        $this->post('/artists/' . $profile->slug . '/follow')->assertRedirect();
        $this->assertSame(1, $profile->fresh()->followers_count);
        $this->get('/artists/' . $profile->slug)->assertInertia(fn (Assert $page) => $page->where('following', true)->where('artist.followers', 1));

        $this->delete('/artists/' . $profile->slug . '/follow')->assertRedirect();
        $this->delete('/artists/' . $profile->slug . '/follow')->assertRedirect();
        $this->assertSame(0, $profile->fresh()->followers_count);

        // Not yourself, and not an artist who isn't approved.
        $this->actingAs($profile->user)->post('/artists/' . $profile->slug . '/follow')->assertStatus(422);
        $this->actingAs($fan)->post('/artists/' . $this->artist(ArtistStatus::Suspended)->slug . '/follow')->assertNotFound();
    }

    public function test_a_suspended_artists_work_leaves_the_shop()
    {
        $profile = $this->artist();
        $artwork = Artwork::factory()->published()->create(['artist_profile_id' => $profile->id]);

        $this->get('/items/' . $artwork->id)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('item.artist.url', '/artists/' . $profile->slug));

        $profile->forceFill(['status' => ArtistStatus::Suspended])->save();
        $this->get('/items/' . $artwork->id)->assertNotFound();
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('hero', null)->has('artworks', 0));
    }

    public function test_the_header_knows_an_approved_artist()
    {
        $profile = $this->artist();
        $this->actingAs($profile->user)->get('/')
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.artist.status', 'approved')->where('auth.user.artist.slug', $profile->slug));
    }
}
