<?php

use App\Support\DefaultPages;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Brings the legal drafts in line with the Bangladesh e-commerce rules (delivery in 5/10 days, refunds in
 * 10 days, complaints, data rights). Only pages the team has never edited are replaced.
 */
return new class extends Migration
{
    public function up(): void
    {
        $defaults = DefaultPages::all();
        foreach (['terms', 'privacy', 'returns', 'shipping'] as $slug) {
            DB::table('pages')->where('slug', $slug)->whereNull('updated_by')->update([
                'body' => $defaults[$slug]['body'], 'body_bn' => $defaults[$slug]['body_bn'], 'updated_at' => now(),
            ]);
        }
        Cache::forget('site-pages.footer');
    }

    public function down(): void
    {
    }
};
