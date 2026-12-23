<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AccountDeletionRequest;
use App\Models\Address;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\Category;
use App\Models\ContactMessage;
use App\Models\User;
use App\Notifications\AccountDeletionUpdate;
use App\Notifications\TeamAccessChanged;
use App\Services\AccountErasure;
use App\Support\ErrorAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TeamCategoriesAndErasureTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);

        return $admin;
    }

    private function order(User $user, string $status, ?array $shipment = null): int
    {
        $id = DB::table('orders')->insertGetId(['number' => 'T-' . uniqid(), 'user_id' => $user->id, 'phone' => '01700000000', 'status' => $status,
            'payment_status' => 'paid', 'payment_method' => 'manual_bkash', 'subtotal' => 100, 'grand_total' => 100, 'shipping_address' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        if ($shipment) {
            DB::table('shipments')->insert($shipment + ['order_id' => $id, 'artist_profile_id' => ArtistProfile::factory()->create()->id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    public function test_an_admin_adds_and_removes_a_moderator(): void
    {
        Notification::fake();
        $person = User::factory()->customer()->create();
        $this->admin();

        $this->post('/admin/team', ['email' => strtoupper($person->email)])->assertSessionHasNoErrors();
        $this->assertTrue($person->fresh()->hasRole(Role::Moderator->value));
        Notification::assertSentTo($person, TeamAccessChanged::class);
        $this->get('/admin/team')->assertInertia(fn (Assert $p) => $p->component('Admin/Team')->has('moderators', 1)->has('admins', 1));
        $this->post('/admin/team', ['email' => $person->email])->assertSessionHasErrors('email'); // already on it

        $this->delete("/admin/team/{$person->id}")->assertSessionHasNoErrors();
        $this->assertFalse($person->fresh()->canAccessAdminPanel());
        $this->assertTrue($person->fresh()->hasRole(Role::Customer->value));
    }

    public function test_only_safe_accounts_become_moderators_and_admins_are_out_of_reach(): void
    {
        $admin = $this->admin();
        $artist = ArtistProfile::factory()->create()->user;
        $unverified = User::factory()->customer()->create(['email_verified_at' => null]);
        $blocked = User::factory()->customer()->create();
        $blocked->forceFill(['status' => 'blocked'])->save();
        foreach (['nobody@example.com', $artist->email, $unverified->email, $blocked->email, $admin->email] as $email) {
            $this->post('/admin/team', ['email' => $email])->assertSessionHasErrors('email');
        }
        $this->assertSame(0, User::role(Role::Moderator->value)->count());

        $other = User::factory()->admin()->create();
        $this->delete("/admin/team/{$other->id}")->assertNotFound();
        $this->assertTrue($other->fresh()->hasRole(Role::Admin->value));
    }

    public function test_team_and_deletion_pages_need_the_right_person_and_a_fresh_password(): void
    {
        $person = User::factory()->customer()->create();
        $this->actingAs(User::factory()->admin()->create())->get('/admin/team')->assertRedirect(route('password.confirm'));

        $this->actingAs(User::factory()->role(Role::Moderator)->create())->withSession(['auth.password_confirmed_at' => time()]);
        $this->get('/admin/team')->assertForbidden();
        $this->post('/admin/team', ['email' => $person->email])->assertForbidden();
        $this->get('/admin/account-deletions')->assertForbidden();
        $this->get('/admin/categories')->assertForbidden();
        $this->post('/admin/categories', ['name' => 'X', 'is_active' => true])->assertForbidden();
    }

    public function test_categories_are_added_changed_and_switched_off_and_only_empty_ones_removed(): void
    {
        $this->admin();
        $this->post('/admin/categories', ['name' => 'Oil Paint', 'name_bn' => 'তেলরং', 'is_active' => true])->assertSessionHasNoErrors();
        $top = Category::where('slug', 'oil-paint')->sole();
        $this->post('/admin/categories', ['name' => 'Rivers', 'parent_id' => $top->id, 'is_active' => true])->assertSessionHasNoErrors();
        $sub = Category::where('slug', 'rivers')->sole();
        $this->post('/admin/categories', ['name' => 'Rivers', 'parent_id' => $top->id, 'is_active' => true])->assertSessionHasErrors('name');
        $this->post('/admin/categories', ['name' => 'Deep', 'parent_id' => $sub->id, 'is_active' => true])->assertSessionHasErrors('parent_id'); // two levels only
        $other = Category::create(['name' => 'Ink', 'slug' => 'ink']);
        $this->put("/admin/categories/{$top->id}", ['name' => 'Oil Paint', 'parent_id' => $other->id, 'is_active' => true])->assertSessionHasErrors('parent_id');
        $this->put("/admin/categories/{$top->id}", ['name' => 'Oil Paint', 'parent_id' => $top->id, 'is_active' => true])->assertSessionHasErrors('parent_id');

        // A new name keeps the address, and an "off" subcategory leaves the menu.
        $this->assertCount(1, Category::menu()->firstWhere('id', $top->id)->children);
        $this->put("/admin/categories/{$sub->id}", ['name' => 'Big rivers', 'parent_id' => $top->id, 'is_active' => false])->assertSessionHasNoErrors();
        $this->assertSame('rivers', $sub->fresh()->slug);
        $this->assertCount(0, Category::menu()->firstWhere('id', $top->id)->children);

        $artwork = Artwork::factory()->create(['category_id' => $sub->id]);
        $artwork->delete(); // even a removed artwork keeps its category
        $this->delete("/admin/categories/{$sub->id}")->assertSessionHasErrors('category');
        $this->delete("/admin/categories/{$top->id}")->assertSessionHasErrors('category');
        $this->delete("/admin/categories/{$other->id}")->assertSessionHasNoErrors();
        $this->assertModelMissing($other);
    }

    public function test_a_customer_asks_for_deletion_with_the_password_and_can_take_it_back(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $user = User::factory()->customer()->create(['password' => 'my-password-1']);
        $this->actingAs($user)->post('/profile/deletion', ['current_password' => 'wrong'])->assertSessionHasErrors('current_password', null, 'deletion');
        $this->assertDatabaseCount('account_deletion_requests', 0);

        $this->post('/profile/deletion', ['current_password' => 'my-password-1'])->assertSessionHasNoErrors();
        $this->post('/profile/deletion', ['current_password' => 'my-password-1']);
        $this->assertDatabaseCount('account_deletion_requests', 1);
        Notification::assertSentTo([$user, $admin], AccountDeletionUpdate::class);
        $this->get('/profile')->assertInertia(fn (Assert $p) => $p->whereNot('deletionAskedAt', null));

        $this->delete('/profile/deletion');
        $this->assertSame(AccountDeletionRequest::WITHDRAWN, AccountDeletionRequest::sole()->status);
        $this->actingAs($admin)->post('/profile/deletion', ['current_password' => 'password'])->assertForbidden();
    }

    public function test_erasing_removes_personal_data_but_keeps_the_order(): void
    {
        Notification::fake();
        $user = User::factory()->customer()->create(['name' => 'Rumi Akter', 'phone' => '01711111111']);
        $email = $user->email;
        $user->update(['name' => 'Rumi A']); // leaves the old name in the change log
        (new Address)->forceFill(['user_id' => $user->id, 'recipient_name' => 'Rumi', 'phone' => '01711111111', 'division' => 'Dhaka', 'district' => 'Dhaka', 'upazila' => 'Savar', 'address_line' => 'House 1'])->save();
        ContactMessage::create(['user_id' => $user->id, 'name' => 'Rumi', 'email' => $email, 'topic' => 'other', 'message' => 'Hello there team']);
        $order = $this->order($user, 'processing', ['status' => 'delivered', 'delivered_at' => now()->subYear()]);
        $ask = AccountDeletionRequest::create(['user_id' => $user->id]);

        $this->admin();
        $this->get('/admin/account-deletions')->assertInertia(fn (Assert $p) => $p->has('open', 1)->where('open.0.blockers', []));
        $this->post("/admin/account-deletions/{$ask->id}/erase")->assertSessionHasNoErrors();

        $gone = $user->fresh();
        $this->assertSame(['Customer', null, 'blocked'], [$gone->name, $gone->phone, $gone->status]);
        $this->assertStringEndsWith('.invalid', $gone->email);
        $this->assertNull($gone->routeNotificationForMail());
        $this->assertDatabaseMissing('addresses', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('contact_messages', ['user_id' => $user->id]);
        $this->assertDatabaseHas('orders', ['id' => $order, 'user_id' => $user->id]);
        $this->assertSame(0, DB::table('activity_log')->where('properties', 'like', '%Rumi%')->orWhere('properties', 'like', "%{$email}%")->count());
        Notification::assertSentOnDemand(AccountDeletionUpdate::class, fn ($n, $c, AnonymousNotifiable $to) => $to->routes['mail'] === $email);
        $this->post("/admin/account-deletions/{$ask->id}/erase")->assertSessionHasErrors('request');
    }

    public function test_an_account_with_something_open_is_not_erased(): void
    {
        $erasure = app(AccountErasure::class);
        $case = function (string $status, ?array $shipment = null) use ($erasure) {
            $user = User::factory()->customer()->create();
            $this->order($user, $status, $shipment);

            return $erasure->blockers($user);
        };
        $this->assertSame(['orders'], $case('pending'));
        $this->assertSame(['orders'], $case('processing', ['status' => 'in_transit']));
        $this->assertSame(['orders'], $case('processing', ['status' => 'delivered', 'delivered_at' => now()->subHour()])); // may still be returned
        $this->assertSame([], $case('processing', ['status' => 'delivered', 'delivered_at' => now()->subYear()]));
        $this->assertSame(['refunds'], $case('cancelled', ['status' => 'cancelled'])); // paid, not paid back
        $this->assertContains('artist', $erasure->blockers(ArtistProfile::factory()->create()->user));

        $user = User::factory()->customer()->create();
        $this->order($user, 'pending');
        $ask = AccountDeletionRequest::create(['user_id' => $user->id]);
        $this->admin();
        $this->post("/admin/account-deletions/{$ask->id}/erase")->assertSessionHasErrors('request');
        $this->assertSame($user->email, $user->fresh()->email);
    }

    public function test_a_fault_on_the_site_is_emailed_once_without_private_details(): void
    {
        config(['security.error_alerts' => true, 'security.error_email' => 'owner@example.com']);
        $fault = new \RuntimeException('Duplicate entry someone@private.com');
        ErrorAlert::send($fault);
        ErrorAlert::send($fault);

        $sent = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $sent);
        $mail = $sent[0]->getOriginalMessage();
        $this->assertSame('owner@example.com', $mail->getTo()[0]->getAddress());
        $this->assertStringContainsString('RuntimeException', $mail->getTextBody());
        $this->assertStringNotContainsString('private.com', $mail->toString());
    }

    public function test_a_broken_mail_server_does_not_make_the_fault_worse(): void
    {
        config(['security.error_alerts' => true, 'security.error_email' => 'owner@example.com']);
        Mail::shouldReceive('raw')->once()->andThrow(new \RuntimeException('SMTP down'));
        ErrorAlert::send(new \LogicException('x'));
    }
}
