<?php

namespace Tests\Feature;

use App\Enums\ArtistStatus;
use App\Enums\ArtworkStatus;
use App\Enums\Role;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\CopyrightReport;
use App\Models\User;
use App\Notifications\CopyrightUpdate;
use App\Services\ArtistAgreement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Copyright reports (step 5.2). */
class CopyrightTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private ArtistProfile $artist;

    private Artwork $artwork;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::Admin->value);
        $this->artist = ArtistProfile::factory()->approved()->create();
        $this->artist->user->assignRole(Role::Artist->value);
        app(ArtistAgreement::class)->accept($this->artist->user, $this->artist, $this->artist->display_name, request());
        $this->artwork = Artwork::factory()->published()->create(['artist_profile_id' => $this->artist->id]);
        ArtworkVariant::factory()->create(['artwork_id' => $this->artwork->id, 'price' => 3000, 'stock' => 1, 'is_active' => true]);
    }

    private function asAdmin(?User $user = null): static
    {
        return $this->actingAs($user ?? $this->admin)->withSession(['auth.password_confirmed_at' => now()->unix()]);
    }

    private function report(array $overrides = [])
    {
        return $this->post("/artworks/{$this->artwork->id}/copyright-report", $overrides + [
            'name' => 'Real Painter', 'email' => 'Painter@Example.com',
            'claim' => 'This is my painting from 2021. I posted it on my page long before this listing.',
            'evidence_url' => 'https://example.com/my-painting', 'confirm' => true,
        ]);
    }

    public function test_anyone_reports_and_only_the_team_hears(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->get($this->artwork->publicUrl(false))->assertInertia(fn ($page) => $page->where('item.copyright_notice', fn ($v) => str_starts_with($v, '©')));
        $this->get("/art/{$this->artwork->slug}/report")->assertOk()->assertInertia(fn ($page) => $page->component('CopyrightReport'));

        $this->report(['claim' => 'too short'])->assertSessionHasErrors('claim');
        $this->report(['confirm' => false])->assertSessionHasErrors('confirm');
        $this->report(['evidence_url' => 'javascript:alert(1)'])->assertSessionHasErrors('evidence_url');
        $this->report()->assertSessionHasNoErrors()->assertSessionHas('copyright_sent', true);
        $r = CopyrightReport::sole();
        $this->assertSame('painter@example.com', $r->reporter_email);
        $this->assertSame(CopyrightReport::OPEN, $r->status);
        Notification::assertSentTo($this->admin, CopyrightUpdate::class, fn ($n) => $n->event === CopyrightUpdate::NEW);
        Notification::assertNotSentTo($this->artist->user, CopyrightUpdate::class);
        Notification::assertSentTimes(CopyrightUpdate::class, 1); // nothing mailed to the address typed in

        // Once per artwork while open; the bot trap saves nothing; the artist can't report their own work.
        $this->report()->assertSessionHasErrors('claim');
        $this->report(['website' => 'http://spam', 'email' => 'bot@example.com'])->assertSessionHas('copyright_sent', true);
        $this->assertSame(1, CopyrightReport::count());
        $this->actingAs($this->artist->user)->post("/artworks/{$this->artwork->id}/copyright-report", [
            'name' => 'x y', 'email' => 'me@example.com', 'claim' => str_repeat('my own work here ', 3), 'confirm' => true,
        ])->assertSessionHasErrors('claim');

        // Customers and artists can't see reports.
        $this->actingAs($this->artist->user)->get('/admin/copyright')->assertRedirect();
        $this->asAdmin()->get('/admin/copyright')->assertOk()->assertInertia(fn ($page) => $page->where('open', 1)->has('rows.data', 1));
    }

    public function test_an_upheld_report_takes_the_artwork_down_for_good(): void
    {
        $this->report();
        $r = CopyrightReport::sole();
        $this->asAdmin()->post("/admin/copyright/{$r->id}/investigate")->assertSessionHasNoErrors();
        $this->assertSame(CopyrightReport::INVESTIGATING, $r->fresh()->status);
        $this->post("/admin/copyright/{$r->id}/uphold", ['note' => ''])->assertSessionHasErrors('note');
        $this->post("/admin/copyright/{$r->id}/uphold", ['note' => 'The reporter posted it in 2021.'])->assertSessionHasNoErrors();

        $this->assertSame(CopyrightReport::UPHELD, $r->fresh()->status);
        $this->assertSame(CopyrightReport::ACTION_TAKEN_DOWN, $r->fresh()->action);
        $this->assertSame(ArtworkStatus::Rejected, $this->artwork->fresh()->status);
        $this->assertSame(ArtistStatus::Approved, $this->artist->fresh()->status);
        $this->get($this->artwork->publicUrl(false))->assertNotFound();
        Notification::assertSentTo($this->artist->user, CopyrightUpdate::class, fn ($n) => $n->event === CopyrightUpdate::TAKEN_DOWN);
        Notification::assertSentTo(new AnonymousNotifiable, CopyrightUpdate::class, fn ($n, $c, $to) => $n->event === CopyrightUpdate::UPHELD
            && $to->routes['mail'] === 'painter@example.com');
        // The artist can't put it back on sale.
        $this->actingAs($this->artist->user)->post("/artist/artworks/{$this->artwork->id}/restore")->assertStatus(409);
        // Decided once.
        $this->asAdmin()->post("/admin/copyright/{$r->id}/dismiss", ['note' => 'Changed my mind'])->assertSessionHasErrors('report');
    }

    public function test_suspending_needs_the_right_and_nobody_handles_their_own(): void
    {
        $this->report();
        $r = CopyrightReport::sole();
        $moderator = User::factory()->create();
        $moderator->assignRole(Role::Moderator->value);
        $this->asAdmin($moderator)->post("/admin/copyright/{$r->id}/uphold", ['note' => 'Clear copy of the original', 'suspend' => true])->assertSessionHasErrors('report');
        $this->assertSame(CopyrightReport::OPEN, $r->fresh()->status);

        // An admin who is also this artist can't decide.
        $this->artist->user->assignRole(Role::Admin->value);
        $this->asAdmin($this->artist->user)->post("/admin/copyright/{$r->id}/dismiss", ['note' => 'It is mine really'])->assertSessionHasErrors('report');

        $this->asAdmin()->post("/admin/copyright/{$r->id}/uphold", ['note' => 'Clear copy of the original', 'suspend' => true])->assertSessionHasNoErrors();
        $this->assertSame(ArtistStatus::Suspended, $this->artist->fresh()->status);
        $this->assertSame(CopyrightReport::ACTION_SUSPENDED, $r->fresh()->action);
    }

    public function test_a_dismissed_report_tells_the_reporter_and_leaves_the_artwork(): void
    {
        $reporter = User::factory()->create(['email' => 'painter@example.com']);
        $this->actingAs($reporter);
        $this->report();
        $r = CopyrightReport::sole();
        $this->assertSame($reporter->id, $r->reporter_user_id);
        $this->asAdmin()->post("/admin/copyright/{$r->id}/dismiss", ['note' => 'The artist showed sketches from 2019.'])->assertSessionHasNoErrors();
        $this->assertSame(CopyrightReport::DISMISSED, $r->fresh()->status);
        $this->assertSame(ArtworkStatus::Approved, $this->artwork->fresh()->status);
        Notification::assertSentTo($reporter, CopyrightUpdate::class, fn ($n) => $n->event === CopyrightUpdate::DISMISSED);
        Notification::assertNotSentTo($this->artist->user, CopyrightUpdate::class);
    }

    public function test_reports_are_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->report(['claim' => 'short']);
        }
        $this->report()->assertStatus(429);
        $this->assertSame(0, CopyrightReport::count());
    }

    public function test_every_email_renders_without_the_claim(): void
    {
        $this->report();
        $r = CopyrightReport::sole();
        $r->forceFill(['resolution_note' => 'Checked'])->save();
        app()->setLocale('bn');
        foreach ([CopyrightUpdate::NEW, CopyrightUpdate::UPHELD, CopyrightUpdate::DISMISSED, CopyrightUpdate::TAKEN_DOWN] as $e) {
            $html = (string) (new CopyrightUpdate($e, $r))->toMail($this->admin)->render();
            $this->assertStringNotContainsString('long before this listing', $html, $e);
            $this->assertStringNotContainsString('Real Painter', $html, $e);
        }
    }
}
