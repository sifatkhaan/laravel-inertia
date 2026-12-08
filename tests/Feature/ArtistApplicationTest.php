<?php

namespace Tests\Feature;

use App\Enums\ArtistStatus;
use App\Models\AgreementAcceptance;
use App\Models\ArtistProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ArtistApplicationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('originals');
        Storage::fake('kyc');
    }

    private function photo(int $width = 800, int $height = 600): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, $width, $height, imagecolorallocate($image, 160, 110, 80));
        ob_start();
        imagejpeg($image, null, 85);

        return UploadedFile::fake()->createWithContent('work.jpg', ob_get_clean());
    }

    private function validProfile(array $overrides = []): array
    {
        return $overrides + [
            'display_name' => 'Nila Rahman',
            'bio' => str_repeat('I paint village life in watercolour and ink. ', 3),
            'division' => 'Khulna',
            'district' => 'Jashore',
            'social_links' => ['facebook' => 'https://facebook.com/nila', 'instagram' => ''],
        ];
    }

    /** A user who has finished the profile and samples steps. */
    private function readyApplicant(): User
    {
        $user = User::factory()->customer()->create(['name' => 'Nila Rahman']);
        $this->actingAs($user)->post('/artist/apply/profile', $this->validProfile());
        $this->post('/artist/apply/media', ['collection' => 'photo', 'file' => $this->photo()]);
        foreach (range(1, 3) as $i) {
            $this->post('/artist/apply/media', ['collection' => 'portfolio', 'file' => $this->photo()]);
        }
        $this->withSession(['auth.password_confirmed_at' => time()])->post('/artist/apply/payout', [
            'type' => 'bkash', 'account_name' => 'Nila Rahman', 'account_number' => '01712345678',
        ]);
        $this->post('/artist/apply/identity', [
            'nid_number' => '1234567890', 'name_on_nid' => 'Nila Rahman', 'date_of_birth' => '1995-04-12',
            'front' => $this->photo(), 'back' => $this->photo(),
        ]);
        $this->post('/artist/apply/fee');

        return $user->fresh();
    }

    public function test_join_page_is_public_and_shows_the_costs()
    {
        $this->get('/artists/join')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Artist/Join')->where('commission', 15)->where('fee', 1000)->where('application', null));
    }

    public function test_application_needs_an_account_with_a_confirmed_email()
    {
        $this->get('/artist/apply/profile')->assertRedirect('/login');

        $unverified = User::factory()->unverified()->create();
        $this->actingAs($unverified)->get('/artist/apply/profile')->assertRedirect(route('verification.notice'));
    }

    public function test_coming_from_sell_your_art_returns_to_the_application_after_log_in()
    {
        $user = User::factory()->customer()->create(['password' => 'secret123']);

        $this->get('/login?artist=1')->assertOk();
        $this->post('/login', ['login' => $user->email, 'password' => 'secret123'])
            ->assertRedirect(route('artist.apply.resume'));
    }

    public function test_profile_is_saved_as_a_draft()
    {
        $user = User::factory()->customer()->create();

        $this->actingAs($user)->post('/artist/apply/profile', $this->validProfile())
            ->assertRedirect(route('artist.apply.samples'));

        $profile = $user->artistProfile()->first();
        $this->assertSame(ArtistStatus::Draft, $profile->status);
        $this->assertSame('nila-rahman', $profile->slug);
        $this->assertSame(['facebook' => 'https://facebook.com/nila'], $profile->social_links);
        $this->assertFalse($user->hasRole('artist')); // the role comes with approval
    }

    public function test_profile_rules()
    {
        $user = User::factory()->customer()->create();

        $this->actingAs($user)->post('/artist/apply/profile', $this->validProfile([
            'bio' => 'Too short.',
            'district' => 'Sylhet', // not in Khulna division
            'website' => 'javascript:alert(1)',
        ]))->assertSessionHasErrors(['bio', 'district', 'website']);

        $this->assertNull($user->artistProfile()->first());
    }

    public function test_bangla_names_get_a_readable_unique_address()
    {
        ArtistProfile::factory()->create(['slug' => 'artist']);
        $user = User::factory()->customer()->create();

        $this->actingAs($user)->post('/artist/apply/profile', $this->validProfile(['display_name' => 'নীলা']));

        $this->assertSame('neela', $user->artistProfile()->first()->slug);

        // A name with nothing to spell in Latin letters still gets a unique address.
        $other = User::factory()->customer()->create();
        $this->actingAs($other)->post('/artist/apply/profile', $this->validProfile(['display_name' => '★★']));
        $this->assertSame('artist-2', $other->artistProfile()->first()->slug);
    }

    public function test_samples_step_needs_a_photo_and_three_works()
    {
        $user = User::factory()->customer()->create();
        $this->actingAs($user)->post('/artist/apply/profile', $this->validProfile());

        $this->post('/artist/apply/samples')->assertSessionHasErrors(['photo', 'portfolio']);

        $this->post('/artist/apply/media', ['collection' => 'photo', 'file' => $this->photo()])->assertSessionHasNoErrors();
        $this->post('/artist/apply/media', ['collection' => 'portfolio', 'file' => $this->photo()]);
        $this->post('/artist/apply/samples')->assertSessionHasErrors('portfolio')->assertSessionDoesntHaveErrors('photo');

        $this->post('/artist/apply/media', ['collection' => 'portfolio', 'file' => $this->photo()]);
        $this->post('/artist/apply/media', ['collection' => 'portfolio', 'file' => $this->photo()]);
        $this->post('/artist/apply/samples')->assertRedirect(route('artist.apply.payout'));

        // Work samples keep their original private; the resized copy is public.
        $sample = $user->artistProfile()->first()->getFirstMedia('portfolio');
        Storage::disk('originals')->assertExists($sample->getPathRelativeToRoot());
        $this->assertTrue($sample->hasGeneratedConversion('thumb'));
    }

    public function test_tiny_pictures_and_other_files_are_refused()
    {
        $user = User::factory()->customer()->create();
        $this->actingAs($user)->post('/artist/apply/profile', $this->validProfile());

        $this->post('/artist/apply/media', ['collection' => 'portfolio', 'file' => $this->photo(200, 200)])->assertSessionHasErrors('file');
        $this->post('/artist/apply/media', ['collection' => 'portfolio', 'file' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf')])
            ->assertSessionHasErrors('file');
        $this->post('/artist/apply/media', ['collection' => 'avatar', 'file' => $this->photo()])->assertSessionHasErrors('collection');
    }

    public function test_someone_else_s_picture_cannot_be_removed()
    {
        $owner = $this->readyApplicant();
        $media = $owner->artistProfile->getFirstMedia('portfolio');

        $other = User::factory()->customer()->create();
        $this->actingAs($other)->post('/artist/apply/profile', $this->validProfile(['display_name' => 'Rafi']));
        $this->delete("/artist/apply/media/{$media->id}")->assertNotFound();

        $this->actingAs($owner)->delete("/artist/apply/media/{$media->id}")->assertRedirect();
        $this->assertCount(2, $owner->artistProfile->fresh()->getMedia('portfolio'));
    }

    public function test_accepting_the_agreement_sends_the_application_and_keeps_proof()
    {
        $user = $this->readyApplicant();

        $this->get('/artist/apply/agreement')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Artist/Apply/Agreement')
            ->where('agreement.html', fn ($html) => str_contains($html, '১৫%') && !str_contains($html, '{commission}')));

        $this->post('/artist/apply/agreement', ['signed_name' => 'Nila Rahman'])->assertSessionHasErrors('accepted');

        $this->post('/artist/apply/agreement', ['accepted' => true, 'signed_name' => 'Nila Rahman'])
            ->assertRedirect(route('artist.apply.status'));

        $profile = $user->artistProfile->fresh();
        $this->assertSame(ArtistStatus::PendingReview, $profile->status);
        $this->assertNotNull($profile->submitted_at);
        $this->assertNotNull($profile->agreement_accepted_at);

        $acceptance = AgreementAcceptance::firstOrFail();
        $this->assertSame('artist-agreement', $acceptance->document);
        $this->assertSame('bn', $acceptance->locale);
        $this->assertSame('Nila Rahman', $acceptance->signed_name);
        $this->assertStringContainsString('কপিরাইট আপনারই থাকবে', $acceptance->body);
    }

    public function test_a_sent_application_cannot_be_changed()
    {
        $user = $this->readyApplicant();
        $this->post('/artist/apply/agreement', ['accepted' => true, 'signed_name' => 'Nila Rahman']);

        $this->get('/artist/apply')->assertRedirect(route('artist.apply.status'));
        $this->get('/artist/apply/profile')->assertRedirect(route('artist.apply.status'));
        $this->post('/artist/apply/profile', $this->validProfile(['display_name' => 'Changed']))->assertForbidden();
        $this->post('/artist/apply/media', ['collection' => 'portfolio', 'file' => $this->photo()])->assertForbidden();
        $this->assertSame('Nila Rahman', $user->artistProfile->fresh()->display_name);

        $this->get('/artist/apply/status')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Artist/Apply/Status')->where('profile.status', 'pending_review'));
    }

    public function test_steps_cannot_be_skipped()
    {
        $user = User::factory()->customer()->create();

        $this->actingAs($user)->get('/artist/apply/samples')->assertRedirect(route('artist.apply.profile'));
        $this->get('/artist/apply/agreement')->assertRedirect(route('artist.apply.profile'));

        $this->post('/artist/apply/profile', $this->validProfile());
        $this->get('/artist/apply/agreement')->assertRedirect(route('artist.apply.samples'));
        $this->get('/artist/apply/payout')->assertRedirect(route('password.confirm'));
        $this->withSession(['auth.password_confirmed_at' => time()])->get('/artist/apply/payout')->assertRedirect(route('artist.apply.samples'));
        $this->post('/artist/apply/agreement', ['accepted' => true, 'signed_name' => 'Nila'])->assertRedirect(route('artist.apply.resume'));
        $this->get('/artist/apply')->assertRedirect(route('artist.apply.samples'));
    }
}
