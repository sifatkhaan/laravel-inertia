<?php

namespace Tests\Feature;

use App\Models\ArtistProfile;
use App\Models\ArtistVerification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** NID check (step 1.3) and the protection of identity documents. */
class ArtistIdentityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('originals');
        Storage::fake('kyc');
        Notification::fake();
    }

    /** A JPEG with a GPS location in its camera data, like a phone photo. */
    private function cardPhoto(int $width = 1200, int $height = 760): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, $width, $height, imagecolorallocate($image, 200, 220, 210));
        ob_start();
        imagejpeg($image);
        $jpeg = ob_get_clean();
        // Insert an APP1 block carrying a recognisable marker (stands in for EXIF GPS data).
        $marker = "Exif\0\0GPS-LAT-23.8103-LON-90.4125";
        $app1 = "\xFF\xE1" . pack('n', strlen($marker) + 2) . $marker;

        return UploadedFile::fake()->createWithContent('nid.jpg', substr($jpeg, 0, 2) . $app1 . substr($jpeg, 2));
    }

    private function applicant(string $name = 'Nila Rahman'): User
    {
        $user = User::factory()->customer()->create(['name' => $name]);
        $this->actingAs($user)->post('/artist/apply/profile', [
            'display_name' => $name, 'bio' => str_repeat('I paint rivers and boats in ink. ', 3),
            'division' => 'Dhaka', 'district' => 'Gazipur',
        ]);
        foreach (['photo', 'portfolio', 'portfolio', 'portfolio'] as $collection) {
            $this->post('/artist/apply/media', ['collection' => $collection, 'file' => $this->cardPhoto(600, 600)]);
        }
        $this->withSession(['auth.password_confirmed_at' => time()]);
        $this->post('/artist/apply/payout', ['type' => 'bkash', 'account_name' => $name, 'account_number' => '01712345678']);

        return $user;
    }

    private function valid(array $overrides = []): array
    {
        return $overrides + [
            'nid_number' => '1990 2612 3456 7', 'name_on_nid' => 'Nila Rahman', 'date_of_birth' => '1990-05-20',
            'front' => $this->cardPhoto(), 'back' => $this->cardPhoto(),
        ];
    }

    private function verificationOf(User $user): ArtistVerification
    {
        return ArtistProfile::where('user_id', $user->id)->firstOrFail()->verification()->firstOrFail();
    }

    public function test_identity_step_needs_the_password_again()
    {
        $user = User::factory()->customer()->create();
        $this->actingAs($user)->get('/artist/apply/identity')->assertRedirect(route('password.confirm'));
        $this->get('/artist/apply/identity/document/front')->assertRedirect(route('password.confirm'));
    }

    public function test_nid_is_encrypted_and_the_photos_are_cleaned_and_encrypted()
    {
        $user = $this->applicant();

        $this->post('/artist/apply/identity', $this->valid())->assertRedirect(route('artist.apply.agreement'));

        $check = $this->verificationOf($user);
        $this->assertSame('1990261234567', $check->nid_number);
        $this->assertSame('4567', $check->nid_last4);
        $this->assertSame('pending', $check->status);
        $row = DB::table('artist_verifications')->first();
        $this->assertStringNotContainsString('1990261234567', $row->nid_number);
        $this->assertStringNotContainsString('1990-05-20', $row->date_of_birth);

        // On disk: encrypted, so not a JPEG and the camera data cannot be read.
        $path = $check->document('front')['path'];
        $stored = Storage::disk('kyc')->get($path);
        $this->assertStringNotContainsString("\xFF\xD8", substr($stored, 0, 2));
        $this->assertStringNotContainsString('GPS-LAT', $stored);

        // The owner gets it back as a fresh JPEG without the location.
        $response = $this->get('/artist/apply/identity/document/front')->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringStartsWith("\xFF\xD8", $response->getContent());
        $this->assertStringNotContainsString('GPS-LAT', $response->getContent());
    }

    public function test_nothing_secret_is_sent_to_the_browser_or_the_log()
    {
        $user = $this->applicant();
        $this->post('/artist/apply/identity', $this->valid());

        $page = $this->get('/artist/apply/identity')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('profile.identity.masked_number', '•••• 4567')
            ->where('profile.identity.front', true)
            ->missing('profile.identity.nid_number')
            ->missing('profile.identity.date_of_birth'));
        $this->assertStringNotContainsString('1990261234567', $page->getContent());
        $this->assertStringNotContainsString('1990-05-20', $page->getContent());
        $this->assertStringNotContainsString('.enc', $page->getContent());

        $logged = Activity::where('subject_type', (new ArtistVerification)->getMorphClass())->firstOrFail()->properties->toJson();
        $this->assertStringNotContainsString('1990261234567', $logged);
        $this->assertStringNotContainsString('1990-05-20', $logged);
        $this->assertStringNotContainsString('.enc', $logged);
    }

    public function test_another_user_cannot_see_someone_else_s_nid()
    {
        $this->applicant();
        $this->post('/artist/apply/identity', $this->valid());

        $other = User::factory()->customer()->create();
        $this->actingAs($other)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/artist/apply/identity/document/front')->assertNotFound();
        $this->get('/artist/apply/identity/document/../../.env')->assertNotFound();

        auth()->logout();
        $this->get('/artist/apply/identity/document/front')->assertRedirect('/login');
    }

    public function test_rules()
    {
        $this->applicant();

        $this->post('/artist/apply/identity', $this->valid(['nid_number' => '12345']))->assertSessionHasErrors('nid_number');
        $this->post('/artist/apply/identity', $this->valid(['date_of_birth' => now()->subYears(17)->toDateString()]))
            ->assertSessionHasErrors('date_of_birth');
        $this->post('/artist/apply/identity', $this->valid(['front' => UploadedFile::fake()->create('nid.pdf', 50, 'application/pdf')]))
            ->assertSessionHasErrors('front');
        $this->post('/artist/apply/identity', $this->valid(['back' => $this->cardPhoto(300, 200)]))->assertSessionHasErrors('back');

        $this->assertDatabaseCount('artist_verifications', 0);
        $this->assertSame([], Storage::disk('kyc')->allFiles());
    }

    public function test_saved_values_are_kept_and_a_replaced_photo_is_deleted()
    {
        $user = $this->applicant();
        $this->post('/artist/apply/identity', $this->valid());
        $check = $this->verificationOf($user);
        $oldFront = $check->document('front')['path'];
        $oldBack = $check->document('back')['path'];
        $check->forceFill(['status' => 'verified'])->save();

        $this->post('/artist/apply/identity', ['name_on_nid' => 'Nila Rahman', 'front' => $this->cardPhoto()])
            ->assertSessionHasNoErrors();

        $check = $this->verificationOf($user);
        $this->assertSame('1990261234567', $check->nid_number);
        $this->assertSame($oldBack, $check->document('back')['path']);
        $this->assertNotSame($oldFront, $check->document('front')['path']);
        Storage::disk('kyc')->assertMissing($oldFront);
        $this->assertSame('pending', $check->status); // changed, so checked again
    }

    public function test_one_nid_on_two_accounts_is_detected()
    {
        $first = $this->applicant('Nila');
        $this->post('/artist/apply/identity', $this->valid());
        $this->applicant('Rafi');
        $this->post('/artist/apply/identity', $this->valid(['name_on_nid' => 'Rafi']));

        $this->assertSame(1, ArtistVerification::latest('id')->first()->duplicates()->count());
    }

    public function test_status_cannot_be_set_from_the_form_and_sent_applications_are_locked()
    {
        $user = $this->applicant();
        $this->post('/artist/apply/identity', $this->valid(['status' => 'verified', 'verified_at' => now()->toDateTimeString()]));
        $this->assertSame('pending', $this->verificationOf($user)->status);
        $this->assertNull($this->verificationOf($user)->verified_at);

        ArtistProfile::where('user_id', $user->id)->first()->forceFill(['status' => 'pending_review'])->save();
        $this->post('/artist/apply/identity', $this->valid(['nid_number' => '9999999999']))->assertForbidden();
        $this->assertSame('1990261234567', $this->verificationOf($user)->nid_number);
    }
}
