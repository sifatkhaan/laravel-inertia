<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Step 2.2: a 64-bit picture fingerprint (difference hash) for every artwork photo, so a copy of
 * someone else's work, even resized or re-saved, can be flagged for the review team.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('image_fingerprints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_id')->unique()->constrained('media')->cascadeOnDelete();
            $table->foreignId('artwork_id')->constrained()->cascadeOnDelete();
            $table->foreignId('artist_profile_id')->constrained()->cascadeOnDelete();
            $table->char('hash', 16)->index();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('image_fingerprints');
    }
};
