<?php

namespace Tests\Feature;

use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\User;
use App\Notifications\CheckoutCode;
use App\Services\Shipping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Ordering without an account: the email is proven with a 6-digit code, then a customer account is made. */
class GuestCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private ArtworkVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Shipping::forgetRates();
        $art = Artwork::factory()->published()->create(['artist_profile_id' => ArtistProfile::factory()->approved()->create()->id]);
        $this->variant = ArtworkVariant::factory()->create(['artwork_id' => $art->id, 'price' => 1500, 'stock' => 2, 'is_active' => true]);
    }

    private function cartAsGuest(): void
    {
        $this->post('/cart/items', ['variant_id' => $this->variant->id])->assertSessionHasNoErrors();
    }

    /** Asks for a code and returns it, read from the email that was sent. */
    private function askCode(string $email = 'rumi@example.test'): string
    {
        $this->post('/checkout/guest/code', ['name' => 'Rumi Akter', 'email' => strtoupper($email)])->assertSessionHasNoErrors();
        $code = null;
        Notification::assertSentOnDemand(CheckoutCode::class, function (CheckoutCode $n, array $channels, AnonymousNotifiable $to) use ($email, &$code) {
            $code = $n->code;

            return $to->routes['mail'] === $email;
        });

        return $code;
    }

    public function test_a_guest_proves_the_email_and_gets_an_account_with_the_cart(): void
    {
        $this->get('/checkout/guest')->assertRedirect('/cart');
        $this->cartAsGuest();
        $this->get('/checkout/guest')->assertOk()->assertInertia(fn ($page) => $page->component('GuestCheckout')->where('pending', null));

        $code = $this->askCode();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        // The code is never kept in plain text.
        $this->assertStringNotContainsString($code, json_encode(session()->all()));
        $this->get('/checkout/guest')->assertInertia(fn ($page) => $page->where('pending.email', 'rumi@example.test'));

        $wrong = $code === '000000' ? '111111' : '000000';
        $this->post('/checkout/guest/verify', ['code' => $wrong])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post('/checkout/guest/verify', ['code' => $code])->assertRedirect('/checkout');
        $this->assertAuthenticated();
        $user = User::where('email', 'rumi@example.test')->sole();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertTrue($user->hasRole('customer'));
        $this->assertSame(1, $user->cart->items()->count());
        $this->get('/checkout')->assertOk();

        // The code works once.
        $this->post('/logout');
        $this->post('/checkout/guest/verify', ['code' => $code])->assertSessionHasErrors('code');
    }

    public function test_a_code_allows_five_tries_and_new_codes_are_limited(): void
    {
        $this->cartAsGuest();
        $code = $this->askCode();
        $wrong = $code === '000000' ? '111111' : '000000';
        for ($i = 0; $i < 5; $i++) {
            $this->post('/checkout/guest/verify', ['code' => $wrong])->assertSessionHasErrors('code');
        }
        // Even the right code no longer works.
        $this->post('/checkout/guest/verify', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();

        // A new code only after a minute.
        $this->post('/checkout/guest/code', ['name' => 'Rumi', 'email' => 'other@example.test'])->assertSessionHasNoErrors();
        $this->post('/checkout/guest/code', ['name' => 'Rumi', 'email' => 'other@example.test'])->assertSessionHasErrors('email');

        $this->post('/checkout/guest/verify', ['code' => 'abc'])->assertSessionHasErrors('code');
        $this->post('/checkout/guest/code', ['name' => 'Rumi', 'email' => 'not-an-email'])->assertSessionHasErrors('email');
    }

    public function test_a_code_expires_after_ten_minutes(): void
    {
        $this->cartAsGuest();
        $code = $this->askCode();
        $this->travel(11)->minutes();
        $this->post('/checkout/guest/verify', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_an_email_that_has_an_account_must_log_in_and_the_code_never_opens_it(): void
    {
        $admin = User::factory()->create(['email' => 'boss@example.test']);
        $admin->assignRole('admin');
        $this->cartAsGuest();

        $code = $this->askCode('boss@example.test');
        $this->post('/checkout/guest/verify', ['code' => $code])->assertRedirect('/login');
        $this->assertGuest();
        $this->assertSame(1, User::where('email', 'boss@example.test')->count());
        $this->get('/login')->assertInertia(fn ($page) => $page->where('login', 'boss@example.test'));
    }

    public function test_signed_in_people_do_not_use_the_guest_steps(): void
    {
        $this->actingAs(User::factory()->create())->get('/checkout/guest')->assertRedirect();
        $this->post('/checkout/guest/code', ['name' => 'X Y', 'email' => 'x@example.test'])->assertRedirect();
        Notification::assertNothingSent();
    }
}
