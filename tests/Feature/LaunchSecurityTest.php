<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Category;
use App\Models\User;
use App\Notifications\StaffLoginCode;
use App\Services\StaffTwoStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** Security review before launch (step 6.4). */
class LaunchSecurityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['security.staff_two_step' => true]);
        $this->admin = User::factory()->create(['email' => 'boss@example.test', 'password' => 'secret-123']);
        $this->admin->assignRole(Role::Admin->value);
    }

    private function codeSent(): string
    {
        $code = null;
        Notification::assertSentTo($this->admin, StaffLoginCode::class, function (StaffLoginCode $n) use (&$code) {
            $code = $n->code;

            return true;
        });

        return $code;
    }

    public function test_the_team_confirms_each_sign_in_with_an_emailed_code(): void
    {
        $this->post('/login', ['login' => 'boss@example.test', 'password' => 'secret-123'])->assertRedirect(route('admin.dashboard'));
        $this->get('/admin/dashboard')->assertRedirect(route('staff.verify'));
        $this->post('/admin/pages/preview', ['body' => 'x'])->assertRedirect(route('staff.verify')); // actions too, not only pages

        $this->get('/admin/verify')->assertOk()->assertInertia(fn ($p) => $p->component('Auth/StaffVerify')->where('email', fn ($e) => !str_contains($e, 'boss@')));
        $code = $this->codeSent();
        $this->get('/admin/verify')->assertOk();
        Notification::assertSentToTimes($this->admin, StaffLoginCode::class, 1); // opening the page again sends no new code

        $wrong = $code === '111111' ? '222222' : '111111';
        $this->post('/admin/verify', ['code' => $wrong])->assertSessionHasErrors('code');
        $this->get('/admin/dashboard')->assertRedirect(route('staff.verify'));
        $this->assertTrue(Activity::where('event', 'staff-code-wrong')->exists());

        $this->post('/admin/verify', ['code' => $code])->assertSessionHasNoErrors()->assertRedirect();
        $this->get('/admin/dashboard')->assertOk();
        $this->assertTrue(Activity::where('event', 'staff-code-ok')->exists());

        // A customer never sees the step.
        $customer = User::factory()->create();
        $this->actingAs($customer)->get('/admin/verify')->assertRedirect();
        $this->actingAs($customer)->get('/orders')->assertOk();
    }

    public function test_a_code_stops_working_after_five_wrong_tries(): void
    {
        $this->actingAs($this->admin)->get('/admin/verify')->assertOk();
        $code = $this->codeSent();
        $wrong = $code === '111111' ? '222222' : '111111';
        for ($i = 0; $i < StaffTwoStep::TRIES; $i++) {
            $this->post('/admin/verify', ['code' => $wrong]);
        }
        $this->post('/admin/verify', ['code' => $code])->assertSessionHasErrors('code');
        $this->get('/admin/dashboard')->assertRedirect(route('staff.verify'));
    }

    public function test_a_trusted_browser_skips_the_code_until_the_password_changes(): void
    {
        $this->actingAs($this->admin)->get('/admin/verify');
        $response = $this->post('/admin/verify', ['code' => $this->codeSent(), 'trust' => true]);
        $cookie = $response->getCookie(StaffTwoStep::COOKIE)?->getValue();
        $this->assertNotEmpty($cookie);

        // A new session in the same browser: no code needed.
        $this->flushSession();
        $this->withCookie(StaffTwoStep::COOKIE, $cookie)->actingAs($this->admin)->get('/admin/dashboard')->assertOk();

        // The same mark doesn't work for another team member.
        $other = User::factory()->create();
        $other->assignRole(Role::Moderator->value);
        $this->flushSession();
        $this->withCookie(StaffTwoStep::COOKIE, $cookie)->actingAs($other)->get('/admin/dashboard')->assertRedirect(route('staff.verify'));

        // A new password ends every trusted browser.
        $this->admin->forceFill(['password' => 'another-secret-456'])->save();
        $this->flushSession();
        $this->withCookie(StaffTwoStep::COOKIE, $cookie)->actingAs($this->admin->fresh())->get('/admin/dashboard')->assertRedirect(route('staff.verify'));
    }

    public function test_pages_carry_a_strict_content_security_policy_with_a_nonce(): void
    {
        $response = $this->get('/')->assertOk();
        $policy = $response->headers->get('Content-Security-Policy');
        $this->assertNotNull($policy);
        $this->assertStringContainsString("object-src 'none'", $policy);
        $this->assertStringContainsString("frame-ancestors 'none'", $policy);
        $this->assertStringNotContainsString("'unsafe-inline' 'nonce", $policy);
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-[A-Za-z0-9]{20,}'/", $policy);
        $this->assertStringNotContainsString('unsafe-eval\'', str_replace("'wasm-unsafe-eval'", '', $policy));
        $this->assertSame('DENY', $response->headers->get('X-Frame-Options'));

        // Each page gets its own nonce.
        $this->assertNotSame($policy, $this->get('/')->headers->get('Content-Security-Policy'));
        // Not on files or JSON.
        $this->assertNull($this->get('/robots.txt')->headers->get('Content-Security-Policy'));
    }

    public function test_sign_in_is_limited_per_address_as_well_as_per_account(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->post('/login', ['login' => "someone{$i}@example.test", 'password' => 'wrong-password']);
        }
        $this->post('/login', ['login' => 'boss@example.test', 'password' => 'secret-123'])->assertStatus(429);
    }

    public function test_the_category_menu_is_cached_until_a_category_changes(): void
    {
        Category::query()->delete();
        $first = Category::create(['name' => 'Paintings', 'slug' => 'paintings', 'type' => 'medium', 'is_active' => true]);
        $this->assertSame(['Paintings'], Category::menu()->pluck('name')->all());
        $this->assertTrue(Cache::has(Category::MENU_CACHE));
        $first->update(['name' => 'Oil paintings']);
        $this->assertFalse(Cache::has(Category::MENU_CACHE));
        $this->assertSame(['Oil paintings'], Category::menu()->pluck('name')->all());
    }

    public function test_the_launch_check_fails_on_a_development_setup(): void
    {
        $this->artisan('launch:check')->assertFailed();
    }
}
