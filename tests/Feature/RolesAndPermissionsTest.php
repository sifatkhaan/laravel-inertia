<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\TestCase;

class RolesAndPermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_migrations_create_all_roles_with_their_permissions()
    {
        foreach (Role::cases() as $role) {
            $this->assertNotNull(RoleModel::findByName($role->value, 'web'));
        }

        $admin = RoleModel::findByName('admin', 'web');
        $this->assertCount(count(Permission::cases()), $admin->permissions);

        $artist = RoleModel::findByName('artist', 'web');
        $this->assertTrue($artist->hasPermissionTo(Permission::ManageOwnArtworks->value));
        $this->assertFalse($artist->hasPermissionTo(Permission::AccessAdminPanel->value));
    }

    public function test_moderator_can_open_admin_panel_but_not_catalog_management()
    {
        $moderator = User::factory()->moderator()->create();

        $this->actingAs($moderator)->get('/admin/dashboard')->assertOk();
        $this->actingAs($moderator)->get('/admin/items')->assertOk();
        $this->actingAs($moderator)->get('/admin/item/create')->assertForbidden();
        $this->actingAs($moderator)->get('/blogs/create')->assertOk();
    }

    public function test_artist_and_customer_cannot_open_admin_panel()
    {
        foreach ([User::factory()->artist()->create(), User::factory()->customer()->create()] as $user) {
            $this->actingAs($user)->get('/admin/dashboard')->assertRedirect(route('index'));
        }
    }

    public function test_admin_has_full_access()
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/admin/item/create')->assertOk();
        $this->actingAs($admin)->get('/blogs/create')->assertOk();
    }

    public function test_roles_and_permissions_are_shared_with_the_frontend()
    {
        $moderator = User::factory()->moderator()->create();

        $this->actingAs($moderator)->get('/admin/dashboard')
            ->assertSee('&quot;roles&quot;:[&quot;moderator&quot;]', false)
            ->assertSee('&quot;access admin panel&quot;', false)
            ->assertDontSee('&quot;manage catalog&quot;', false);
    }

    public function test_login_sends_panel_users_to_dashboard_and_others_home()
    {
        $moderator = User::factory()->moderator()->create(['password' => 'secret123']);
        $this->post('/login', ['login' => $moderator->email, 'password' => 'secret123'])
            ->assertRedirect(route('admin.dashboard'));
        $this->post('/logout');

        $customer = User::factory()->customer()->create(['password' => 'secret123']);
        $this->post('/login', ['login' => $customer->email, 'password' => 'secret123'])
            ->assertRedirect(route('index'));
    }
}
