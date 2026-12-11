<?php

use App\Support\DefaultPages;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Step 6.1: pages the team edits (legal pages, About, Contact) with a place in the footer, and first drafts of
 * them. Existing pages, such as the Artist Agreement, are left as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->string('footer_group', 10)->nullable()->after('is_published'); // help, legal
            $table->unsignedSmallInteger('sort_order')->default(0)->after('footer_group');
            $table->foreignId('updated_by')->nullable()->after('sort_order')->constrained('users')->nullOnDelete();
        });
        Schema::table('banners', function (Blueprint $table) {
            $table->string('button_text', 40)->nullable()->after('link_url');
            $table->string('button_text_bn', 40)->nullable()->after('button_text');
        });

        foreach (DefaultPages::all() as $slug => $p) {
            if (DB::table('pages')->where('slug', $slug)->exists()) {
                continue;
            }
            DB::table('pages')->insert([
                'slug' => $slug, 'title' => $p['title'], 'title_bn' => $p['title_bn'], 'body' => $p['body'], 'body_bn' => $p['body_bn'],
                'is_published' => $p['published'], 'footer_group' => $p['footer'], 'sort_order' => $p['sort'],
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        DB::table('pages')->where('slug', 'artist-agreement')->whereNull('footer_group')->update(['footer_group' => 'legal', 'sort_order' => 4]);
    }

    public function down(): void
    {
        Schema::table('banners', fn (Blueprint $table) => $table->dropColumn(['button_text', 'button_text_bn']));
        Schema::table('pages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('updated_by');
            $table->dropColumn(['footer_group', 'sort_order']);
        });
    }
};
