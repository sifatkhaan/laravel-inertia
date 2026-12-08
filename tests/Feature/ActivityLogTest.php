<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_artwork_price_and_setting_changes_are_recorded_with_who_did_it()
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $artwork = Artwork::factory()->create(['title' => 'Old title']);
        $variant = ArtworkVariant::factory()->create(['artwork_id' => $artwork->id, 'price' => 100000]);

        $artwork->update(['title' => 'New title']);
        $variant->update(['price' => 150000]);
        Setting::set('locale.default', 'en');

        $titleChange = Activity::where('subject_type', $artwork->getMorphClass())->where('event', 'updated')->latest('id')->first();
        $this->assertSame('Old title', $titleChange->properties['old']['title']);
        $this->assertSame('New title', $titleChange->properties['attributes']['title']);
        $this->assertTrue($titleChange->causer->is($admin));

        $priceChange = Activity::where('subject_type', $variant->getMorphClass())->where('event', 'updated')->first();
        $this->assertEquals(150000, $priceChange->properties['attributes']['price']);

        $this->assertTrue(Activity::where('subject_type', (new Setting)->getMorphClass())->exists());
    }

    public function test_saving_without_a_tracked_change_writes_nothing()
    {
        $artwork = Artwork::factory()->create();
        $before = Activity::count();

        $artwork->touch();

        $this->assertSame($before, Activity::count());
    }

    public function test_sign_ins_failed_sign_ins_and_role_changes_go_to_the_security_log()
    {
        $user = User::factory()->customer()->create(['password' => 'secret123']);

        $this->post('/login', ['login' => $user->email, 'password' => 'wrong-one']);
        $failed = Activity::inLog('security')->where('event', 'login failed')->first();
        $this->assertSame($user->email, $failed->properties['login']);
        $this->assertStringNotContainsString('wrong-one', $failed->properties->toJson());

        $this->post('/login', ['login' => $user->email, 'password' => 'secret123']);
        $this->assertTrue(Activity::inLog('security')->where('event', 'login')->where('causer_id', $user->id)->exists());

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $user->assignRole(Role::Artist->value);
        $roleChange = Activity::inLog('security')->where('event', 'role added')->latest('id')->first();
        $this->assertSame(['artist'], $roleChange->properties['roles']);
        $this->assertTrue($roleChange->causer->is($admin));
    }

    public function test_only_admins_can_open_the_activity_log()
    {
        $admin = User::factory()->admin()->create();
        Artwork::factory()->create(['title' => 'Logged artwork']);

        $this->actingAs($admin)->get('/admin/activity')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/ActivityLog')
                ->where('activities.data.0.subject.name', 'Logged artwork'));

        $this->actingAs($admin)->get('/admin/activity?log=security')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('log', 'security'));

        $this->actingAs(User::factory()->moderator()->create())->get('/admin/activity')->assertForbidden();
        $this->actingAs(User::factory()->customer()->create())->get('/admin/activity')->assertRedirect(route('index'));
    }

    public function test_backups_go_to_their_own_disk_and_include_uploads()
    {
        $slashes = fn ($path) => str_replace(DIRECTORY_SEPARATOR, '/', $path);

        $this->assertSame(['backups'], config('backup.backup.destination.disks'));
        $this->assertSame($slashes(storage_path('app/backups')), $slashes(config('filesystems.disks.backups.root')));
        $included = array_map($slashes, config('backup.backup.source.files.include'));
        $this->assertContains($slashes(storage_path('app/originals')), $included);
        $this->assertContains($slashes(storage_path('app/public')), $included);
        $this->assertContains(config('database.default'), config('backup.backup.source.databases'));
    }
}
