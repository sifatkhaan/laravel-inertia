<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Step 1.4: the registration fee comes from the active registration plan only
 * (one place to change it), and a coupon can be counted only once per registration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coupon_redemptions', function (Blueprint $table) {
            $table->unique(['coupon_id', 'redeemable_type', 'redeemable_id'], 'coupon_redemptions_once');
        });

        Schema::table('artist_registrations', function (Blueprint $table) {
            // Set when the coupon was counted (application sent); after that the fee is locked.
            $table->timestamp('locked_at')->nullable()->after('amount_due');
        });

        // The fee lived in two places; the plan is now the only one.
        $fee = DB::table('settings')->where('key', 'registration.fee')->value('value');
        if ($fee !== null) {
            DB::table('registration_plans')->where('name', 'Standard')->update(['fee' => json_decode($fee), 'updated_at' => now()]);
            DB::table('settings')->where('key', 'registration.fee')->delete();
        }
        Cache::forget('settings.all');
    }

    public function down(): void
    {
        $fee = DB::table('registration_plans')->where('is_active', true)->orderBy('id')->value('fee') ?? 1000;
        DB::table('settings')->insertOrIgnore([
            'key' => 'registration.fee', 'value' => json_encode((float) $fee), 'created_at' => now(), 'updated_at' => now(),
        ]);
        Cache::forget('settings.all');

        Schema::table('artist_registrations', fn (Blueprint $table) => $table->dropColumn('locked_at'));
        Schema::table('coupon_redemptions', function (Blueprint $table) {
            $table->dropUnique('coupon_redemptions_once');
        });
    }
};
