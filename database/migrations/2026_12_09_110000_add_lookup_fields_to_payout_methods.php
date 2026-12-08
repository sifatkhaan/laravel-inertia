<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The account number stays encrypted. Next to it:
 * - the last 4 digits, so screens and the activity log never need the full number;
 * - a keyed hash (HMAC) of the number, so the same account used by two artists
 *   can be spotted without decrypting anything.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payout_methods', function (Blueprint $table) {
            $table->string('account_last4', 4)->nullable()->after('account_number');
            $table->string('account_fingerprint', 64)->nullable()->after('account_last4')->index();
        });
    }

    public function down(): void
    {
        Schema::table('payout_methods', function (Blueprint $table) {
            $table->dropIndex(['account_fingerprint']);
            $table->dropColumn(['account_last4', 'account_fingerprint']);
        });
    }
};
