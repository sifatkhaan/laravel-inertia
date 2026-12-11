<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Step 5.2: what the team did about a copyright report, and when someone started looking at it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('copyright_reports', function (Blueprint $table) {
            $table->string('action', 20)->nullable()->after('status'); // none, taken_down, suspended
            $table->foreignId('handled_by')->nullable()->after('resolution_note')->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable()->after('handled_by');
            $table->index(['artwork_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('copyright_reports', function (Blueprint $table) {
            $table->dropIndex(['artwork_id', 'status']);
            $table->dropConstrainedForeignId('handled_by');
            $table->dropColumn(['action', 'handled_at']);
        });
    }
};
