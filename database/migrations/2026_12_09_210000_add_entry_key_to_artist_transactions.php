<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Step 4.1: each automatic ledger line gets a unique key ("sale:item:12"), so the same sale can never be
 * written twice, even if a step runs twice. Adjustments made by the team record who made them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('artist_transactions', function (Blueprint $table) {
            $table->string('entry_key', 80)->nullable()->unique()->after('reference_id');
            $table->foreignId('created_by')->nullable()->after('description')->constrained('users')->nullOnDelete();
            $table->index(['artist_profile_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('artist_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropUnique(['entry_key']);
            $table->dropColumn('entry_key');
            $table->dropIndex(['artist_profile_id', 'id']);
        });
    }
};
