<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function register(array $overrides = [])
    {
        return $this->post('/register', array_merge([
            'name' => 'Mitu Akter',
            'email' => 'Mitu@Example.test',
            'phone' => '+880 1712-345678',
            'password' => 'paint-1234',
            'password_confirmation' => 'paint-1234',
        ], $overrides));
    }

    public function test_auth_pages_render_for_guests()
    {
        foreach (['/login', '/register', '/forgot-password', '/reset-password/some-token?email=a@b.test'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_customer_can_register_and_gets_a_verification_email()
    {
        Notification::fake();

        $this->register()->assertRedirect(route('verification.notice'));

        $user = User::firstWhere('email', 'mitu@example.test');
        $this->assertNotNull($user);
        $this->assertSame('01712345678', $user->phone);
        $this->assertTrue($user->hasRole('customer'));
        $this->assertSame('bn', $user->fresh()->locale);
        $this->assertFalse($user->hasVerifiedEmail());
        $this->assertAuthenticatedAs($user);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_registration_validates_input()
    {
        User::factory()->create(['email' => 'taken@example.test', 'phone' => '01812345678']);

        $this->register([
            'email' => 'taken@example.test',
            'phone' => '01812345678',
            'password' => 'short',
            'password_confirmation' => 'different',
        ])->assertSessionHasErrors(['email', 'phone', 'password']);

        $this->register(['email' => 'new@example.test', 'phone' => '12345'])->assertSessionHasErrors('phone');
        $this->assertGuest();
    }

    public function test_registration_survives_a_mail_outage()
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);

        $this->register()->assertRedirect(route('verification.notice'));
        $this->assertDatabaseHas('users', ['email' => 'mitu@example.test']);
    }

    public function test_email_can_be_verified_with_the_signed_link_only()
    {
        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id, 'hash' => sha1($user->email),
        ]);

        $this->actingAs($user)->get($url . 'tampered')->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());

        $this->actingAs($user)->get($url)->assertRedirect(route('index'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->actingAs($user)->get('/verify-email')->assertRedirect(route('index'));
    }

    public function test_verification_email_can_be_resent()
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get('/verify-email')->assertOk();
        $this->actingAs($user)->post('/email/verification-notification')->assertSessionHas('status', 'verification-link-sent');
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_user_can_log_in_with_email_or_phone_and_last_login_is_recorded()
    {
        $user = User::factory()->customer()->create([
            'email' => 'rina@example.test', 'phone' => '01912345678', 'password' => 'secret-123',
        ]);

        $this->post('/login', ['login' => 'RINA@example.test', 'password' => 'secret-123'])->assertRedirect(route('index'));
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->post('/logout');

        $this->post('/login', ['login' => '+8801912-345678', 'password' => 'secret-123'])->assertRedirect(route('index'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_password_fails_and_too_many_attempts_lock_the_account()
    {
        $user = User::factory()->create(['password' => 'secret-123']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['login' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('login');
        }
        $this->post('/login', ['login' => $user->email, 'password' => 'secret-123'])->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_blocked_users_cannot_log_in_and_are_signed_out()
    {
        $user = User::factory()->customer()->create(['password' => 'secret-123']);
        $user->forceFill(['status' => 'blocked'])->save();

        $this->post('/login', ['login' => $user->email, 'password' => 'secret-123'])->assertSessionHasErrors('login');
        $this->assertGuest();

        $this->actingAs($user)->get('/profile')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_password_can_be_reset_with_the_emailed_token()
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        $this->post('/forgot-password', ['email' => $user->email])->assertSessionHas('status');
        $this->post('/forgot-password', ['email' => 'nobody@example.test'])->assertSessionHas('status');

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
            $this->post('/reset-password', [
                'token' => 'wrong-token', 'email' => $user->email,
                'password' => 'new-pass-123', 'password_confirmation' => 'new-pass-123',
            ])->assertSessionHasErrors('email');

            $this->post('/reset-password', [
                'token' => $notification->token, 'email' => $user->email,
                'password' => 'new-pass-123', 'password_confirmation' => 'new-pass-123',
            ])->assertRedirect(route('login'));

            return true;
        });

        $user->refresh();
        $this->assertTrue(Hash::check('new-pass-123', $user->password));
        $this->assertTrue($user->hasVerifiedEmail());
    }

    public function test_profile_can_be_updated_and_a_new_email_needs_verification()
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'old@example.test']);

        $this->actingAs($user)->get('/profile')->assertOk();

        $this->actingAs($user)->patch('/profile', [
            'name' => 'New Name', 'email' => 'old@example.test', 'phone' => '01612345678', 'locale' => 'en',
        ])->assertSessionHas('status', 'profile-updated');
        $user->refresh();
        $this->assertSame(['New Name', '01612345678', 'en'], [$user->name, $user->phone, $user->locale]);
        $this->assertTrue($user->hasVerifiedEmail());

        $this->actingAs($user)->patch('/profile', [
            'name' => 'New Name', 'email' => 'new@example.test', 'phone' => '', 'locale' => 'bn',
        ])->assertSessionHas('status', 'profile-updated-verify-email');
        $user->refresh();
        $this->assertFalse($user->hasVerifiedEmail());
        $this->assertNull($user->phone);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_profile_rejects_another_users_email_and_bad_locale()
    {
        User::factory()->create(['email' => 'someone@example.test']);
        $user = User::factory()->create();

        $this->actingAs($user)->patch('/profile', [
            'name' => 'x', 'email' => 'someone@example.test', 'locale' => 'fr',
        ])->assertSessionHasErrors(['email', 'locale']);
    }

    public function test_password_change_needs_the_current_password()
    {
        $user = User::factory()->create(['password' => 'secret-123']);

        $this->actingAs($user)->put('/profile/password', [
            'current_password' => 'wrong', 'password' => 'new-pass-123', 'password_confirmation' => 'new-pass-123',
        ])->assertSessionHasErrorsIn('password', 'current_password');

        $this->actingAs($user)->put('/profile/password', [
            'current_password' => 'secret-123', 'password' => 'new-pass-123', 'password_confirmation' => 'new-pass-123',
        ])->assertSessionHas('status', 'password-updated');
        $this->assertTrue(Hash::check('new-pass-123', $user->fresh()->password));
    }

    public function test_guests_are_sent_to_login_and_users_away_from_guest_pages()
    {
        $this->get('/profile')->assertRedirect('/login');
        $this->get('/verify-email')->assertRedirect('/login');

        $this->actingAs(User::factory()->create())->get('/login')->assertRedirect('/');
        $this->get('/register')->assertRedirect('/');
    }
}
