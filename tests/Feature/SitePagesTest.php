<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Banner;
use App\Models\Blog;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use App\Services\ArtistAgreement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** Site pages, home banners and the journal (step 6.1). */
class SitePagesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Setting::set('order.return_window_days', 9);
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::Admin->value);
    }

    private function asAdmin(?User $user = null): static
    {
        return $this->actingAs($user ?? $this->admin)->withSession(['auth.password_confirmed_at' => now()->unix()]);
    }

    public function test_published_pages_are_public_with_numbers_from_the_settings_and_drafts_are_hidden(): void
    {
        $this->get('/p/returns')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Page')
            ->where('page.slug', 'returns')
            ->where('page.html', fn ($html) => str_contains($html, \App\Support\LocalNumber::digits(9)) && !str_contains($html, '{return_days}')));
        \App\Models\Page::where('slug', 'shipping')->update(['is_published' => false]);
        \Illuminate\Support\Facades\Cache::forget('site-pages.footer');
        $this->get('/p/shipping')->assertNotFound(); // a draft
        $this->get('/p/nothing-here')->assertNotFound();

        // The footer lists the published ones only.
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('sitePages', fn ($pages) => collect($pages)->pluck('slug')->contains('terms')
            && !collect($pages)->pluck('slug')->contains('shipping')));
    }

    public function test_a_page_can_never_carry_a_script_or_a_javascript_link(): void
    {
        $evil = "Hi <script>alert(1)</script> <img src=x onerror=alert(2)>\n\n[click](javascript:alert(3)) [ok](/shop)";
        Page::where('slug', 'shipping')->update(['body' => $evil, 'body_bn' => $evil]);
        $this->get('/p/shipping')->assertOk()->assertInertia(fn (Assert $p) => $p->where('page.html', fn ($html) => !str_contains($html, '<script')
            && !str_contains($html, 'onerror') && !str_contains($html, 'javascript:') && str_contains($html, 'href="/shop"')));
    }

    public function test_steps_numbered_in_bangla_digits_become_a_list(): void
    {
        $html = \App\Services\SitePages::html("১. প্রথম\n২. দ্বিতীয়\n\nদাম ২. ৫");
        $this->assertStringContainsString('<ol>', $html);
        $this->assertSame(2, substr_count($html, '<li>'));
        $this->assertStringContainsString('দাম ২. ৫', $html); // only at the start of a line
    }

    public function test_only_content_staff_edit_pages_with_the_password_and_every_change_is_logged(): void
    {
        $page = Page::where('slug', 'terms')->first();
        $customer = User::factory()->create();
        $this->asAdmin($customer)->get('/admin/pages')->assertRedirect();
        $this->asAdmin($customer)->put("/admin/pages/{$page->id}", ['title' => 'x', 'body' => 'x', 'is_published' => true])->assertRedirect();
        $this->assertSame('Terms of service', $page->fresh()->title);

        $moderator = User::factory()->create();
        $moderator->assignRole(Role::Moderator->value);
        $this->asAdmin($moderator)->get('/admin/pages')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Admin/Pages/Index'));

        // Saving asks for the password again.
        $this->actingAs($this->admin)->flushSession();
        $this->put("/admin/pages/{$page->id}", ['title' => 'Terms', 'body' => 'New terms', 'is_published' => true])->assertRedirect(route('password.confirm'));

        $this->asAdmin()->put("/admin/pages/{$page->id}", ['title' => 'Terms', 'title_bn' => 'শর্ত', 'body' => 'New terms', 'is_published' => true, 'footer_group' => 'legal'])
            ->assertSessionHasNoErrors();
        $this->assertSame('New terms', $page->fresh()->body);
        $this->assertSame($this->admin->id, $page->fresh()->updated_by);
        $this->assertTrue(Activity::where('subject_type', Page::class)->where('subject_id', $page->id)->where('event', 'updated')->exists());

        // A new page can't take one of the site's own addresses or a bad one.
        $this->asAdmin()->post('/admin/pages', ['slug' => 'admin', 'title' => 'x', 'body' => 'x', 'is_published' => false])->assertSessionHasErrors('slug');
        $this->asAdmin()->post('/admin/pages', ['slug' => '../etc', 'title' => 'x', 'body' => 'x', 'is_published' => false])->assertSessionHasErrors('slug');
        $this->asAdmin()->post('/admin/pages', ['slug' => 'gift-cards', 'title' => 'Gift cards', 'body' => 'Soon', 'is_published' => true, 'footer_group' => 'help'])
            ->assertSessionHasNoErrors();
        $this->get('/p/gift-cards')->assertOk();
    }

    public function test_changing_the_artist_agreement_keeps_it_published_and_needs_a_new_acceptance(): void
    {
        $page = Page::where('slug', ArtistAgreement::DOCUMENT)->first();
        $before = app(ArtistAgreement::class)->version();
        $this->asAdmin()->put("/admin/pages/{$page->id}", ['title' => $page->title, 'body' => $page->body . "\n\n- One more rule.", 'body_bn' => $page->body_bn, 'is_published' => false])
            ->assertSessionHasNoErrors();
        $this->assertTrue($page->fresh()->is_published);
        $this->assertNotSame($before, app(ArtistAgreement::class)->version());
    }

    public function test_banners_are_clean_pictures_with_safe_links_and_show_only_within_their_dates(): void
    {
        $picture = UploadedFile::fake()->image('banner.jpg', 1400, 500);
        $this->asAdmin()->post('/admin/banners', ['title' => 'Spring', 'link_url' => 'javascript:alert(1)', 'is_active' => true, 'image' => $picture])
            ->assertSessionHasErrors('link_url');
        $this->asAdmin()->post('/admin/banners', ['title' => 'Spring', 'link_url' => '//evil.example', 'is_active' => true, 'image' => $picture])
            ->assertSessionHasErrors('link_url');
        $this->asAdmin()->post('/admin/banners', ['title' => 'Tiny', 'is_active' => true, 'image' => UploadedFile::fake()->image('s.jpg', 300, 200)])
            ->assertSessionHasErrors('image');

        $this->asAdmin()->post('/admin/banners', ['title' => 'Spring', 'title_bn' => 'বসন্ত', 'link_url' => '/shop?kind=painting', 'button_text' => 'See', 'is_active' => true, 'image' => $picture])
            ->assertSessionHasNoErrors();
        $banner = Banner::sole();
        $this->assertStringEndsWith('.webp', $banner->image);
        Storage::disk('public')->assertExists($banner->image);

        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('banners.0.title', 'বসন্ত')->where('banners.0.url', '/shop?kind=painting'));

        $banner->update(['starts_at' => now()->addDay()]);
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('banners', []));
        $banner->update(['starts_at' => null, 'ends_at' => now()->subMinute()]);
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('banners', []));

        $customer = User::factory()->create();
        $this->asAdmin($customer)->delete("/admin/banners/{$banner->id}")->assertRedirect();
        $this->assertModelExists($banner);
        $file = $banner->image;
        $this->asAdmin()->delete("/admin/banners/{$banner->id}")->assertSessionHasNoErrors();
        $this->assertModelMissing($banner);
        Storage::disk('public')->assertMissing($file);
    }

    public function test_the_team_edits_and_removes_journal_posts(): void
    {
        $this->asAdmin()->post('/blogs', ['title' => 'First', 'body' => 'Hello', 'image' => UploadedFile::fake()->image('c.png', 800, 500)])->assertSessionHasNoErrors();
        $blog = Blog::sole();
        $this->assertStringEndsWith('.webp', $blog->image);

        $this->asAdmin()->get('/admin/journal')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Admin/Blogs')->where('posts.data.0.title', 'First'));
        $this->asAdmin()->put("/blogs/{$blog->id}", ['title' => 'First, again', 'body' => 'Hello there'])->assertSessionHasNoErrors();
        $this->assertSame('First, again', $blog->fresh()->title);

        $customer = User::factory()->create();
        $this->asAdmin($customer)->put("/blogs/{$blog->id}", ['title' => 'x', 'body' => 'x'])->assertRedirect();
        $this->asAdmin($customer)->delete("/blogs/{$blog->id}")->assertRedirect();
        $this->assertModelExists($blog);

        $file = $blog->image;
        $this->asAdmin()->delete("/blogs/{$blog->id}")->assertSessionHasNoErrors();
        $this->assertModelMissing($blog);
        Storage::disk('public')->assertMissing($file);
    }
}
