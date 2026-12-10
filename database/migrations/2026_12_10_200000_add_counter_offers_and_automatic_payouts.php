<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two changes:
 *  - price offers: instead of declining, the artist may answer once with a final price ("counter"), which the
 *    customer accepts or declines. The price agreed is what the order is charged and the commission worked on.
 *  - withdrawals: money that is free to withdraw is set aside for the artist's checked account automatically.
 *    The artist confirms with a code sent by email, or stops it; unanswered, it goes ahead after a while.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->decimal('counter_amount', 12, 2)->nullable()->after('amount');
            $table->timestamp('countered_at')->nullable()->after('responded_at');
        });

        Schema::table('artist_profiles', function (Blueprint $table) {
            $table->boolean('auto_payout')->default(true)->after('commission_rate');
        });

        Schema::table('payouts', function (Blueprint $table) {
            $table->boolean('automatic')->default(false)->after('status');
            $table->timestamp('release_at')->nullable()->after('automatic');
            $table->string('confirm_code')->nullable()->after('release_at'); // a hash, never the code
            $table->unsignedTinyInteger('confirm_attempts')->default(0)->after('confirm_code');
            $table->timestamp('confirmed_at')->nullable()->after('confirm_attempts');
            $table->index(['status', 'release_at']);
        });
    }

    public function down(): void
    {
        Schema::table('payouts', function (Blueprint $table) {
            $table->dropIndex(['status', 'release_at']);
            $table->dropColumn(['automatic', 'release_at', 'confirm_code', 'confirm_attempts', 'confirmed_at']);
        });
        Schema::table('artist_profiles', fn (Blueprint $table) => $table->dropColumn('auto_payout'));
        Schema::table('offers', fn (Blueprint $table) => $table->dropColumn(['counter_amount', 'countered_at']));
    }
};
