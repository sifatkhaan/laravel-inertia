<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\User;
use App\Notifications\NewWorkFromArtist;
use App\Services\Followers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Following artists and hearing about their new work (step 5.3). */
class FollowTest extends TestCase
{
    use RefreshDatabase;

    private ArtistProfile $artist;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->artist = ArtistProfile::factory()->approved()->create();
        $this->artist->user->assignRole(Role::Artist->value);
    }

    private function follower(): User
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post("/artists/{$this->artist->slug}/follow")->assertSessionHasNoErrors();

        return $user;
    }

    private function newWork(): Artwork
    {
        return Artwork::factory()->published()->create(['artist_profile_id' => $this->artist->id, 'followers_told_at' => null]);
    }

    public function test_followers_hear_about_new_work_once(): void
    {
        $wants = $this->follower();
        $quiet = $this->follower();
        $this->actingAs($quiet)->patch("/following/{$this->artist->slug}/emails", ['on' => false])->assertSessionHasNoErrors();
        $stranger = User::factory()->create();

        $artwork = $this->newWork();
        Followers::announce($artwork);
        Followers::announce($artwork); // a second approval doesn't repeat it

        Notification::assertSentToTimes($wants, NewWorkFromArtist::class, 1);
        Notification::assertNotSentTo($quiet, NewWorkFromArtist::class);
        Notification::assertNotSentTo($stranger, NewWorkFromArtist::class);
        $this->assertNotNull($artwork->fresh()->followers_told_at);

        $html = (string) (new NewWorkFromArtist($artwork))->toMail($wants)->render();
        $this->assertStringContainsString($artwork->publicUrl(), $html);
        $this->assertStringContainsString('/following', $html);
    }

    public function test_the_following_page_lists_artists_and_their_work(): void
    {
        $user = $this->follower();
        $this->newWork();
        $this->actingAs($user)->get('/following')->assertOk()->assertInertia(fn ($page) => $page->component('Account/Following')
            ->has('artists', 1)->where('artists.0.slug', $this->artist->slug)->where('artists.0.emails', true)->has('artworks', 1));

        // Unfollowed: gone from the page, and no more emails.
        $this->delete("/artists/{$this->artist->slug}/follow");
        $this->get('/following')->assertInertia(fn ($page) => $page->has('artists', 0)->has('artworks', 0));
        Followers::announce($this->newWork());
        Notification::assertNotSentTo($user, NewWorkFromArtist::class);

        // Only for artists one follows; guests are sent to log in.
        $this->patch("/following/{$this->artist->slug}/emails", ['on' => true])->assertNotFound();
        auth()->logout();
        $this->get('/following')->assertRedirect('/login');
    }

    public function test_a_suspended_artists_followers_are_not_emailed(): void
    {
        $user = $this->follower();
        $artwork = $this->newWork();
        $this->artist->forceFill(['status' => \App\Enums\ArtistStatus::Suspended])->save();
        Followers::announce($artwork->fresh());
        Notification::assertNotSentTo($user, NewWorkFromArtist::class);
    }
}
