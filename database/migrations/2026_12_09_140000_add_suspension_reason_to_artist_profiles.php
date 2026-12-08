<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Step 1.5: why an approved artist was suspended (shown to the artist). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('artist_profiles', function (Blueprint $table) {
            $table->text('suspension_reason')->nullable()->after('rejection_reason');
        });
    }

    public function down(): void
    {
        Schema::table('artist_profiles', fn (Blueprint $table) => $table->dropColumn('suspension_reason'));
    }
};
