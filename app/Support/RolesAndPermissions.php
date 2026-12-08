<?php

namespace App\Support;

use App\Enums\Permission;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissions
{
    /**
     * Create every role and permission and sync the role → permission map.
     * Safe to run repeatedly (used by a migration and by the seeder).
     */
    public static function sync(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Permission::cases() as $permission) {
            PermissionModel::findOrCreate($permission->value, 'web');
        }

        foreach (Permission::forRoles() as $role => $permissions) {
            RoleModel::findOrCreate($role, 'web')
                ->syncPermissions(array_map(fn (Permission $p) => $p->value, $permissions));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
