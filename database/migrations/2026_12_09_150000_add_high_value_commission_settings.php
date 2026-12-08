<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Step 1.7: lower commission on expensive work, an optional cap per artwork, and the
 * non-circumvention period; the Artist Agreement text gains both.
 */
return new class extends Migration
{
    private const SETTINGS = [
        // The part of a price above each amount is charged at that (lower) rate.
        'commission.tiers' => [['above' => 100000, 'rate' => 10]],
        // Most commission on one artwork, in taka; null = no cap.
        'commission.max_per_item' => null,
        // Months a buyer met on the platform must be dealt with only through it.
        'bypass.lock_months' => 12,
    ];

    public function up(): void
    {
        foreach (self::SETTINGS as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => json_encode($value), 'created_at' => now(), 'updated_at' => now()]);
        }

        DB::table('pages')->where('slug', 'artist-agreement')->update([
            'body' => file_get_contents(database_path('content/artist-agreement.en.md')),
            'body_bn' => file_get_contents(database_path('content/artist-agreement.bn.md')),
            'updated_at' => now(),
        ]);
        cache()->forget('settings.all');
    }

    public function down(): void
    {
        DB::table('settings')->whereIn('key', array_keys(self::SETTINGS))->delete();
        cache()->forget('settings.all');
    }
};
