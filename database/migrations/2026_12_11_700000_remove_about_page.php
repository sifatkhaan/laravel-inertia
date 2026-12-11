<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** The About page is not wanted (owner's decision, 2026-12-11). */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('pages')->where('slug', 'about')->delete();
        Cache::forget('site-pages.footer');
    }

    public function down(): void
    {
        // Not brought back: write a new page from the admin panel if it is ever needed.
    }
};
