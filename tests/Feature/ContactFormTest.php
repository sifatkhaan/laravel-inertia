<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\ContactMessage;
use App\Models\Page;
use App\Models\User;
use App\Notifications\NewContactMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** The Contact page's form, the team's list, and the About page being gone. */
class ContactFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_anyone_can_write_and_the_team_reads_it(): void
    {
        Notification::fake();
        $admin = User::factory()->create();
        $admin->assignRole(Role::Admin->value);

        $this->get('/p/contact')->assertOk()->assertInertia(fn ($p) => $p->component('Page')->where('page.slug', 'contact'));
        $this->assertFalse(Page::where('slug', 'about')->exists());
        $this->get('/p/about')->assertNotFound();

        $send = fn (array $over = []) => $this->post('/contact', $over + ['name' => 'Nila', 'email' => 'nila@example.com', 'topic' => 'order', 'message' => 'Where is my order ART-2612-00009? <script>x</script>']);
        $send(['topic' => 'hack'])->assertSessionHasErrors('topic');
        $send(['message' => 'short'])->assertSessionHasErrors('message');
        $send(['email' => 'not an email'])->assertSessionHasErrors('email');
        $send()->assertSessionHasNoErrors();
        // A bot filling the hidden field is told "sent", and nothing is kept.
        $send(['website' => 'http://spam.example'])->assertSessionHasNoErrors();
        $this->assertSame(1, ContactMessage::count());
        Notification::assertSentTo($admin, NewContactMessage::class);
        // Limited: 6 tries every 10 minutes.
        $send()->assertStatus(302);
        $send()->assertStatus(429);

        // A signed-in person writes as themselves.
        $member = User::factory()->create(['email' => 'rumi@example.com']);
        $this->actingAs($member)->post('/contact', ['name' => 'Someone Else', 'email' => 'other@example.com', 'topic' => 'other', 'message' => 'Hello there, a question.']);
        $this->assertSame('rumi@example.com', ContactMessage::latest('id')->value('email'));

        // Only the team sees the messages, after the password; they mark them answered.
        $this->actingAs($member)->withSession(['auth.password_confirmed_at' => now()->unix()])->get('/admin/contact')->assertRedirect();
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => now()->unix()])->get('/admin/contact')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Admin/ContactMessages')->where('counts.new', ContactMessage::count()));
        $first = ContactMessage::oldest('id')->first();
        $this->post("/admin/contact/{$first->id}/handled")->assertSessionHasNoErrors();
        $this->assertSame('handled', $first->fresh()->status);
        $this->assertSame($admin->id, $first->fresh()->handled_by);
    }
}
