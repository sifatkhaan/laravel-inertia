<?php

namespace Tests\Feature;

use App\Models\Artwork;
use App\Models\Category;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

class LocalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_bangla_is_the_default_language()
    {
        $this->get('/')->assertOk()
            ->assertSee('<html lang="bn">', false)
            ->assertInertia(fn (Assert $page) => $page->where('locale', 'bn'));
    }

    public function test_site_default_comes_from_settings()
    {
        Setting::set('locale.default', 'en');

        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('locale', 'en'));
    }

    public function test_visitor_can_switch_language_for_the_session()
    {
        $this->from('/')->post('/locale', ['locale' => 'en'])->assertRedirect('/');
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('locale', 'en'));

        $this->post('/locale', ['locale' => 'fr'])->assertSessionHasErrors('locale');
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('locale', 'en'));
    }

    public function test_signed_in_user_language_is_saved_and_used_on_next_visit()
    {
        $user = User::factory()->create(['locale' => 'bn']);

        $this->actingAs($user)->post('/locale', ['locale' => 'en']);
        $this->assertSame('en', $user->fresh()->locale);

        // A new session (another device) still gets English.
        $this->flushSession();
        $this->actingAs($user->fresh())->get('/')->assertInertia(fn (Assert $page) => $page->where('locale', 'en'));
    }

    public function test_server_messages_are_translated()
    {
        $customer = User::factory()->customer()->create(['locale' => 'bn']);

        $this->actingAs($customer)->get('/admin/dashboard')
            ->assertSessionHasErrors(['access' => 'ওই পাতায় যাওয়ার অনুমতি আপনার নেই।']);

        $this->post('/logout');
        $this->post('/login', ['login' => 'nobody@example.test', 'password' => 'wrong-password'])
            ->assertSessionHasErrors(['login' => __('auth.failed', [], 'bn')]);
    }

    public function test_validation_messages_are_in_bangla_with_bangla_field_names()
    {
        $this->post('/register', [])->assertSessionHasErrors(['name' => 'নাম দিতে হবে।']);

        $this->post('/locale', ['locale' => 'en']);
        $this->post('/register', [])->assertSessionHasErrors(['name' => 'The name field is required.']);
    }

    public function test_new_account_keeps_the_language_it_signed_up_in()
    {
        $this->post('/locale', ['locale' => 'en']);
        $this->post('/register', [
            'name' => 'Overseas Buyer', 'email' => 'buyer@example.test',
            'password' => 'secret-pass-123', 'password_confirmation' => 'secret-pass-123',
        ])->assertRedirect();

        $this->assertSame('en', User::where('email', 'buyer@example.test')->value('locale'));
    }

    public function test_emails_go_out_in_the_users_language()
    {
        Notification::fake();
        $user = User::factory()->unverified()->create(['locale' => 'bn']);

        $user->sendEmailVerificationNotification();

        Notification::assertSentTo($user, VerifyEmail::class, function ($notification, $channels, $notifiable, $locale) {
            return $locale === 'bn'
                && $notification->toMail($notifiable)->subject === 'Verify Email Address'; // translated when rendered in bn
        });
        $this->assertSame('ইমেইল ঠিকানা নিশ্চিত করুন', __('Verify Email Address', [], 'bn'));
    }

    public function test_bangla_names_are_used_with_english_fallback()
    {
        $category = Category::create(['name' => 'Water Color', 'name_bn' => 'জলরং', 'slug' => 'water-color']);
        $artwork = Artwork::factory()->published()->create([
            'category_id' => $category->id, 'title' => 'Tree Root', 'title_bn' => 'গাছের শিকড়',
            'description' => 'English text', 'description_bn' => null,
        ]);

        $this->get("/art/{$artwork->slug}")->assertInertia(fn (Assert $page) => $page
            ->where('item.title', 'গাছের শিকড়')
            ->where('item.description', 'English text') // no Bangla description: English shown
            ->where('item.category.name', 'জলরং')
            ->where('categories.0.name', 'জলরং'));

        $this->post('/locale', ['locale' => 'en']);
        $this->get("/art/{$artwork->slug}")->assertInertia(fn (Assert $page) => $page
            ->where('item.title', 'Tree Root')
            ->where('categories.0.name', 'Water Color'));
    }

    public function test_every_interface_text_has_a_bangla_translation()
    {
        $bangla = json_decode(file_get_contents(lang_path('bn.json')), true, flags: JSON_THROW_ON_ERROR);
        $missing = [];

        $files = Finder::create()->files()->in([resource_path('js'), app_path()])->name(['*.jsx', '*.js', '*.php']);
        foreach ($files as $file) {
            preg_match_all('/\b(?:t|__)\(\s*(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)")/', $file->getContents(), $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                $key = stripslashes($match[1] !== '' ? $match[1] : ($match[2] ?? ''));
                if ($key !== '' && !preg_match('/^[a-z_]+\.[a-z_.]+$/', $key) && !array_key_exists($key, $bangla)) {
                    $missing[] = "{$key}  ({$file->getRelativePathname()})";
                }
            }
        }

        $this->assertSame([], array_values(array_unique($missing)), 'Add these texts to lang/bn.json');
    }
}
