<?php

use App\Support\RolesAndPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create roles/permissions, move each user's old `users.role` value into
     * the role tables (admin stays admin, everyone else becomes customer),
     * then drop the old column.
     */
    public function up(): void
    {
        RolesAndPermissions::sync();

        if (!Schema::hasColumn('users', 'role')) {
            return;
        }

        $roleIds = DB::table('roles')->pluck('id', 'name');

        DB::table('users')->select('id', 'role')->orderBy('id')->each(function ($user) use ($roleIds) {
            $role = $user->role === 'admin' ? 'admin' : 'customer';
            DB::table('model_has_roles')->insertOrIgnore([
                'role_id' => $roleIds[$role],
                'model_type' => App\Models\User::class,
                'model_id' => $user->id,
            ]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('user')->after('email');
        });

        $adminIds = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'admin')
            ->where('model_has_roles.model_type', App\Models\User::class)
            ->pluck('model_id');

        DB::table('users')->whereIn('id', $adminIds)->update(['role' => 'admin']);
    }
};
