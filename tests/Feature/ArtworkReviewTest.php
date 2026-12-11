<?php

namespace Tests\Feature;

use App\Enums\ArtworkStatus;
use App\Enums\Role;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\Category;
use App\Models\User;
use App\Notifications\ArtworkReviewed;
use App\Services\ArtistAgreement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** The artwork review queue (step 2.5). */
class ArtworkReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('originals');
        Notification::fake();
    }

    private function artist(string $name = 'Nila Rahman', ?User $user = null): ArtistProfile
    {
        $profile = ArtistProfile::factory()->approved()->create(['display_name' => $name] + ($user ? ['user_id' => $user->id] : []));
        $profile->user->assignRole(Role::Artist->value);
        app(ArtistAgreement::class)->accept($profile->user, $profile, $profile->display_name, request());

        return $profile;
    }

    /** An artwork sent for review the way an artist does it: details, a photo, then "send". */
    private function sent(ArtistProfile $artist, string $title = 'River at dusk', int $seed = 1): Artwork
    {
        $category = Category::firstOrCreate(['slug' => 'test-paintings'], ['name' => 'Paintings', 'is_active' => true]);
        $this->actingAs($artist->user)->post('/artist/artworks', [
            'title_en' => $title, 'description_en' => 'A watercolour of the river at dusk, painted on site.',
            'category_id' => $category->id, 'kind' => 'painting', 'width' => 40, 'height' => 30, 'unit' => 'cm',
            'ready_to_ship_days' => 3, 'price' => 12000,
        ])->assertSessionHasNoErrors();
        $artwork = Artwork::where('artist_profile_id', $artist->id)->latest('id')->firstOrFail();
        $this->post("/artist/artworks/{$artwork->id}/images", ['file' => $this->photo($seed)])->assertSessionHasNoErrors();
        $this->post("/artist/artworks/{$artwork->id}/submit")->assertSessionHasNoErrors();

        return $artwork->fresh();
    }

    private function photo(int $seed): UploadedFile
    {
        $image = imagecreatetruecolor(1600, 2000);
        mt_srand($seed);
        imagefill($image, 0, 0, imagecolorallocate($image, mt_rand(0, 255), 120, 200));
        for ($i = 0; $i < 40; $i++) {
            $x = mt_rand(0, 1600);
            $y = mt_rand(0, 2000);
            imagefilledrectangle($image, $x, $y, $x + mt_rand(100, 500), $y + mt_rand(100, 500), imagecolorallocate($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)));
        }
        $path = tempnam(sys_get_temp_dir(), 'rev') . '.jpg';
        imagejpeg($image, $path, 90);

        return new UploadedFile($path, 'photo.jpg', 'image/jpeg', null, true);
    }

    private function staff(Role $role = Role::Moderator): User
    {
        $user = User::factory()->create(['name' => 'Reviewer Rina']);
        $user->assignRole($role->value);
        $this->actingAs($user);

        return $user;
    }

    public function test_only_staff_who_review_artworks_get_in(): void
    {
        $artwork = $this->sent($this->artist());

        $this->actingAs($artwork->artist->user)->get('/admin/reviews')->assertRedirect(); // an artist is not staff
        $this->post("/admin/reviews/{$artwork->id}/approve")->assertRedirect();
        $customer = User::factory()->customer()->create();
        $this->actingAs($customer)->get("/admin/reviews/{$artwork->id}")->assertRedirect();

        // Moderators review artworks (they can't manage artists or money).
        $this->staff(Role::Moderator);
        $this->get('/admin/reviews')->assertOk()
            ->assertInertia(fn ($page) => $page->component('Admin/Reviews/Index')->has('artworks.data', 1)
                ->where('artworks.data.0.id', $artwork->id)->where('counts.pending', 1));
        $this->get("/admin/reviews/{$artwork->id}")->assertOk()->assertInertia(fn ($page) => $page->component('Admin/Reviews/Show')
            ->where('artwork.status', 'pending_review')->has('artwork.photos', 1)->where('copies', []));
        $this->assertSame(ArtworkStatus::PendingReview, $artwork->fresh()->status);
    }

    public function test_approving_puts_it_on_sale_and_tells_the_artist(): void
    {
        $artist = $this->artist();
        $first = $this->sent($artist, 'First');
        $second = $this->sent($artist, 'Second', 2);
        $fan = \App\Models\User::factory()->create();
        \Illuminate\Support\Facades\DB::table('artist_follows')->insert(['user_id' => $fan->id, 'artist_profile_id' => $artist->id, 'notify' => true]);
        $reviewer = $this->staff();

        $this->get('/art/' . $first->slug)->assertNotFound(); // not public while waiting

        $this->post("/admin/reviews/{$first->id}/approve", ['note' => 'Lovely light.'])
            ->assertRedirect(route('admin.reviews.show', $second->id)); // straight on to the next one waiting

        $first->refresh();
        $this->assertSame(ArtworkStatus::Approved, $first->status);
        $this->assertNotNull($first->published_at);
        $this->assertSame($reviewer->id, $first->reviewed_by);
        $this->assertNull($first->rejection_reason);
        $this->get('/art/' . $first->slug)->assertOk();
        Notification::assertSentTo($artist->user, ArtworkReviewed::class, fn ($n) => $n->event === 'approved' && $n->message === 'Lovely light.');
        Notification::assertSentTo($fan, \App\Notifications\NewWorkFromArtist::class); // followers hear about it (step 5.3)
        $this->assertTrue(Activity::where('log_name', 'review')->where('subject_id', $first->id)->where('causer_id', $reviewer->id)->exists());

        // Deciding again from an old page does nothing.
        $this->post("/admin/reviews/{$first->id}/reject", ['reason' => 'Changed my mind about this one.'])
            ->assertSessionHasErrors('decision');
        $this->assertSame(ArtworkStatus::Approved, $first->fresh()->status);
    }

    public function test_asking_for_changes_sends_it_back_with_the_reason_and_the_artist_can_send_it_again(): void
    {
        $artist = $this->artist();
        $artwork = $this->sent($artist);
        $this->staff();

        $this->post("/admin/reviews/{$artwork->id}/changes", ['reason' => 'Too short'])->assertSessionHasErrors('reason');
        $this->post("/admin/reviews/{$artwork->id}/changes", ['reason' => 'Please add a photo of the back of the painting.'])
            ->assertRedirect(route('admin.reviews.index'));

        $this->assertSame(ArtworkStatus::ChangesRequested, $artwork->fresh()->status);
        Notification::assertSentTo($artist->user, ArtworkReviewed::class, fn ($n) => $n->event === 'changes_requested');

        // The artist sees the reason, can change the artwork and send it again.
        $this->actingAs($artist->user)->get("/artist/artworks/{$artwork->id}/edit")
            ->assertInertia(fn ($page) => $page->where('artwork.reason', 'Please add a photo of the back of the painting.')->where('artwork.editable', true));
        $this->post("/artist/artworks/{$artwork->id}/images", ['file' => $this->photo(5)])->assertSessionHasNoErrors();
        $this->post("/artist/artworks/{$artwork->id}/submit")->assertSessionHasNoErrors();
        $this->assertSame(ArtworkStatus::PendingReview, $artwork->fresh()->status);
    }

    public function test_rejecting_needs_a_reason(): void
    {
        $artist = $this->artist();
        $artwork = $this->sent($artist);
        $this->staff(Role::Admin);

        $this->post("/admin/reviews/{$artwork->id}/reject", ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post("/admin/reviews/{$artwork->id}/reject", ['reason' => 'This is a print of a famous painting, not an original.'])->assertRedirect();

        $artwork->refresh();
        $this->assertSame(ArtworkStatus::Rejected, $artwork->status);
        $this->assertSame('This is a print of a famous painting, not an original.', $artwork->rejection_reason);
        $this->assertNull($artwork->published_at);
        Notification::assertSentTo($artist->user, ArtworkReviewed::class, fn ($n) => $n->event === 'rejected');
    }

    public function test_nobody_reviews_their_own_artwork(): void
    {
        // An admin who is also an artist.
        $admin = User::factory()->create();
        $admin->assignRole(Role::Admin->value);
        $artwork = $this->sent($this->artist('Admin Artist', $admin));

        $this->actingAs($admin)->get("/admin/reviews/{$artwork->id}")->assertOk()->assertInertia(fn ($page) => $page->where('artwork.own', true));
        $this->post("/admin/reviews/{$artwork->id}/approve")
            ->assertSessionHasErrors(['decision' => __('You cannot review your own artwork. Another team member must do it.')]);
        $this->assertSame(ArtworkStatus::PendingReview, $artwork->fresh()->status);
        Notification::assertNothingSent();
    }

    public function test_approval_waits_for_ready_photos_and_drafts_cannot_be_decided(): void
    {
        $artwork = $this->sent($this->artist());
        $this->staff();

        $photo = $artwork->getFirstMedia('images');
        $photo->markAsConversionNotGenerated('large')->save();
        $this->post("/admin/reviews/{$artwork->id}/approve")->assertSessionHasErrors('decision');
        $this->assertSame(ArtworkStatus::PendingReview, $artwork->fresh()->status);

        $artwork->forceFill(['status' => ArtworkStatus::Draft])->save();
        $this->post("/admin/reviews/{$artwork->id}/changes", ['reason' => 'Please add more photos of it.'])->assertSessionHasErrors('decision');
        $this->assertSame(ArtworkStatus::Draft, $artwork->fresh()->status);
    }

    public function test_a_photo_like_another_artists_work_is_flagged_even_if_that_came_later(): void
    {
        $nila = $this->artist('Nila Rahman');
        $rafi = $this->artist('Rafi Ahmed');
        $original = $this->sent($nila, 'Original', 7);
        $this->staff();
        // Nothing alike yet.
        $this->get("/admin/reviews/{$original->id}")->assertInertia(fn ($page) => $page->where('copies', []));

        // Later, another artist sends the same picture.
        $copy = $this->sent($rafi, 'Copy', 7);
        $this->staff();
        $this->get('/admin/reviews')->assertInertia(fn ($page) => $page->where('artworks.data.1.copy_warning', true));

        // Both review pages show the other one, even the one uploaded first.
        foreach ([[$original, $copy], [$copy, $original]] as [$looking, $other]) {
            $this->get("/admin/reviews/{$looking->id}")->assertInertia(fn ($page) => $page->has('copies', 1)
                ->where('copies.0.artwork_id', $other->id)->where('copies.0.same_artist', false)->where('copies.0.distance', 0)
                ->where('copies.0.photo', 1));
        }
        $this->assertSame(2, DB::table('image_fingerprints')->count());
    }
}
