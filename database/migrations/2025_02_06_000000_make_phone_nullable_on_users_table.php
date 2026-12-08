<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * users.phone was added as NOT NULL without a default, which breaks
     * creating users that have no phone. (Raw SQL: doctrine/dbal is not installed.)
     */
    public function up()
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE users MODIFY phone VARCHAR(255) NULL');
        }
    }

    public function down()
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("UPDATE users SET phone = '' WHERE phone IS NULL");
            DB::statement('ALTER TABLE users MODIFY phone VARCHAR(255) NOT NULL');
        }
    }
};
