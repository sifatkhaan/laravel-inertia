<?php

use App\Support\RolesAndPermissions;
use Illuminate\Database\Migrations\Migration;

/** Creates the new "view activity log" permission and gives it to admins. */
return new class extends Migration
{
    public function up(): void
    {
        RolesAndPermissions::sync();
    }

    public function down(): void
    {
        // The permission is harmless if left behind; the enum no longer lists it after a rollback.
    }
};
