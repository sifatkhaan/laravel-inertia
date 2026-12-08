<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * The old shop tables, now copied into the marketplace tables.
 * Not reversible: to go back, restore storage/app/backups/before-step-0.4.sql.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::disableForeignKeyConstraints();
        foreach (['sales', 'item_stocks', 'items', 'author_ratings', 'authors', 'dimensions', 'media', 'sub_categories'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::enableForeignKeyConstraints();
    }

    public function down(): void
    {
        throw new RuntimeException('The old shop tables cannot be recreated; restore the database backup taken before step 0.4.');
    }
};
