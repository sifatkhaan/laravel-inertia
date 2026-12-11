<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Step 5.3: followers choose whether new work is emailed; artworks remember when followers were told. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('artist_follows', function (Blueprint $table) {
            $table->boolean('notify')->default(true)->after('artist_profile_id');
        });
        Schema::table('artworks', function (Blueprint $table) {
            $table->timestamp('followers_told_at')->nullable()->after('published_at');
        });
        // Work already in the shop is not news: followers hear only about what is published from now on.
        DB::table('artworks')->whereNotNull('published_at')->update(['followers_told_at' => DB::raw('published_at')]);
    }

    public function down(): void
    {
        Schema::table('artist_follows', fn (Blueprint $table) => $table->dropColumn('notify'));
        Schema::table('artworks', fn (Blueprint $table) => $table->dropColumn('followers_told_at'));
    }
};
