<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shop filters (step 2.6): indexes for the filters and sorts, the size class for artworks saved before it
 * was worked out, and the starting lists of materials, styles and subjects artists choose from.
 */
return new class extends Migration
{
    private const MATERIALS = [
        'oil' => ['Oil', 'তেলরং'], 'gouache' => ['Gouache', 'গোয়াশ'], 'pastel' => ['Pastel', 'প্যাস্টেল'],
        'charcoal' => ['Charcoal', 'চারকোল'], 'pencil' => ['Pencil', 'পেন্সিল'], 'mixed-media' => ['Mixed media', 'মিশ্র মাধ্যম'],
        'terracotta' => ['Terracotta', 'টেরাকোটা'], 'wood' => ['Wood', 'কাঠ'], 'metal' => ['Metal', 'ধাতু'],
        'stone' => ['Stone', 'পাথর'], 'bamboo-cane' => ['Bamboo and cane', 'বাঁশ-বেত'], 'jute' => ['Jute', 'পাট'],
        'textile' => ['Textile', 'কাপড়'],
    ];

    private const STYLES = [
        'realism' => ['Realism', 'বাস্তবধর্মী'], 'abstract' => ['Abstract', 'বিমূর্ত'], 'folk' => ['Folk', 'লোকশিল্প'],
        'contemporary' => ['Contemporary', 'সমকালীন'], 'minimal' => ['Minimal', 'মিনিমাল'],
        'impressionism' => ['Impressionism', 'ইমপ্রেশনিজম'], 'calligraphy' => ['Calligraphy', 'ক্যালিগ্রাফি'],
    ];

    private const SUBJECTS = [
        'nature' => ['Nature', 'প্রকৃতি'], 'village' => ['Village life', 'গ্রামবাংলা'], 'river' => ['Rivers and boats', 'নদী ও নৌকা'],
        'people' => ['People', 'মানুষ'], 'portrait' => ['Portrait', 'প্রতিকৃতি'], 'animals' => ['Animals and birds', 'পশুপাখি'],
        'flowers' => ['Flowers', 'ফুল'], 'city' => ['City', 'শহর'], 'still-life' => ['Still life', 'স্থিরচিত্র'],
        'spiritual' => ['Spiritual', 'আধ্যাত্মিক'], 'heritage' => ['Heritage and history', 'ঐতিহ্য ও ইতিহাস'],
        'liberation-war' => ['Liberation War', 'মুক্তিযুদ্ধ'],
    ];

    public function up(): void
    {
        Schema::table('artworks', function (Blueprint $table) {
            $table->index(['status', 'published_at']);
            $table->index('kind');
            $table->index('orientation');
            $table->index('size_class');
            $table->index('color_family');
        });
        Schema::table('artwork_variants', function (Blueprint $table) {
            $table->index(['artwork_id', 'is_active', 'type', 'price']);
        });
        Schema::table('tags', function (Blueprint $table) {
            $table->index('type');
        });

        // Small (< 45 cm), medium (< 90 cm) or large, by the longest side (same rule as Artwork::sizeClass).
        DB::table('artworks')->whereNull('size_class')->whereNotNull('width')->whereNotNull('height')->orderBy('id')
            ->each(function ($row) {
                $longest = max((float) $row->width, (float) $row->height, (float) $row->depth) * ($row->unit === 'inch' ? 2.54 : 1);
                DB::table('artworks')->where('id', $row->id)
                    ->update(['size_class' => $longest < 45 ? 'small' : ($longest < 90 ? 'medium' : 'large')]);
            });

        $now = now();
        foreach (self::MATERIALS as $slug => [$name, $bn]) {
            if (!DB::table('materials')->where('slug', $slug)->exists()) {
                DB::table('materials')->insert(['slug' => $slug, 'name' => $name, 'name_bn' => $bn, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        foreach (['style' => self::STYLES, 'subject' => self::SUBJECTS] as $type => $tags) {
            foreach ($tags as $slug => [$name, $bn]) {
                if (!DB::table('tags')->where('slug', $slug)->exists()) {
                    DB::table('tags')->insert(['slug' => $slug, 'name' => $name, 'name_bn' => $bn, 'type' => $type, 'created_at' => $now, 'updated_at' => $now]);
                }
            }
        }
    }

    public function down(): void
    {
        // The lists stay (artworks may use them); only the indexes go.
        Schema::table('tags', fn (Blueprint $table) => $table->dropIndex(['type']));
        Schema::table('artwork_variants', fn (Blueprint $table) => $table->dropIndex(['artwork_id', 'is_active', 'type', 'price']));
        Schema::table('artworks', function (Blueprint $table) {
            $table->dropIndex(['status', 'published_at']);
            $table->dropIndex(['kind']);
            $table->dropIndex(['orientation']);
            $table->dropIndex(['size_class']);
            $table->dropIndex(['color_family']);
        });
    }
};
