<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Artist application (step 1.1): when it was sent for review, and proof of which
 * agreement text the artist accepted (the exact words, in the language they read it).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('artist_profiles', function (Blueprint $table) {
            $table->timestamp('submitted_at')->nullable()->after('agreement_accepted_at');
        });

        Schema::create('agreement_acceptances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('artist_profile_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('document', 40);     // artist-agreement (later: terms, …)
            $table->string('version', 40);      // hash of the text shown
            $table->string('locale', 5);
            $table->longText('body');           // the exact text that was accepted
            $table->string('signed_name', 100); // full name typed as a signature
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('accepted_at');
            $table->timestamps();
            $table->index(['document', 'user_id']);
        });

        if (!DB::table('pages')->where('slug', 'artist-agreement')->exists()) {
            DB::table('pages')->insert([
                'slug' => 'artist-agreement',
                'title' => 'Artist Agreement',
                'title_bn' => 'শিল্পী চুক্তি',
                'body' => file_get_contents(database_path('content/artist-agreement.en.md')),
                'body_bn' => file_get_contents(database_path('content/artist-agreement.bn.md')),
                'is_published' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('agreement_acceptances');
        Schema::table('artist_profiles', fn (Blueprint $table) => $table->dropColumn('submitted_at'));
        DB::table('pages')->where('slug', 'artist-agreement')->delete();
    }
};
