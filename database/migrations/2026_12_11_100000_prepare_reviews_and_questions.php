<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Step 5.1: reviews from buyers whose parcel arrived (checked by the team before they show), and questions
 * about an artwork (shown once the artist answers). Who moderated what is kept, with the reason for hiding.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->string('hidden_reason', 300)->nullable()->after('status');
            $table->foreignId('moderated_by')->nullable()->after('hidden_reason')->constrained('users')->nullOnDelete();
            $table->timestamp('moderated_at')->nullable()->after('moderated_by');
            $table->index(['artwork_id', 'status']);
        });

        Schema::table('artwork_questions', function (Blueprint $table) {
            $table->foreignId('answered_by')->nullable()->after('answered_at')->constrained('users')->nullOnDelete();
            $table->string('hidden_reason', 300)->nullable()->after('status');
            $table->foreignId('hidden_by')->nullable()->after('hidden_reason')->constrained('users')->nullOnDelete();
            $table->index(['artwork_id', 'status']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('artwork_questions', function (Blueprint $table) {
            $table->dropIndex(['artwork_id', 'status']);
            $table->dropIndex(['user_id', 'status']);
            $table->dropConstrainedForeignId('answered_by');
            $table->dropConstrainedForeignId('hidden_by');
            $table->dropColumn('hidden_reason');
        });
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropIndex(['artwork_id', 'status']);
            $table->dropConstrainedForeignId('moderated_by');
            $table->dropColumn(['hidden_reason', 'moderated_at']);
        });
    }
};
