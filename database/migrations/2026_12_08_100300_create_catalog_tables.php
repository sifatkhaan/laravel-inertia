<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // categories: subcategories become children (parent_id); rows move over in step 0.4.
        Schema::table('categories', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->after('id')->constrained('categories')->nullOnDelete();
            $table->string('name_bn')->nullable()->after('name');
            $table->string('slug')->nullable()->unique()->after('name_bn');
            $table->string('type', 10)->default('2d')->after('slug'); // 2d, 3d, other
            $table->string('icon', 50)->nullable()->after('type');
            $table->unsignedInteger('sort_order')->default(0)->after('icon');
            $table->boolean('is_active')->default(true)->after('sort_order');
        });

        Schema::table('materials', function (Blueprint $table) {
            $table->string('name_bn')->nullable()->after('name');
            $table->string('slug')->nullable()->unique()->after('name_bn');
        });

        foreach (['categories', 'materials'] as $tableName) {
            foreach (DB::table($tableName)->get(['id', 'name']) as $row) {
                DB::table($tableName)->where('id', $row->id)
                    ->update(['slug' => Str::slug($row->name) ?: (string) $row->id]);
            }
        }

        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('name_bn')->nullable();
            $table->string('slug')->unique();
            $table->string('type', 20)->default('style'); // style, subject
            $table->timestamps();
        });

        Schema::create('artworks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artist_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('title_bn')->nullable();
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->text('story')->nullable();
            $table->unsignedSmallInteger('year_created')->nullable();
            $table->string('kind', 20)->default('painting'); // painting, sketch, sculpture, photography, digital, craft
            $table->string('surface', 20)->nullable(); // paper, canvas, board, wood, metal, other
            $table->decimal('width', 8, 2)->nullable();
            $table->decimal('height', 8, 2)->nullable();
            $table->decimal('depth', 8, 2)->nullable();
            $table->string('unit', 5)->default('cm');
            $table->decimal('weight_kg', 8, 2)->nullable();
            $table->string('orientation', 10)->nullable(); // portrait, landscape, square
            $table->string('size_class', 10)->nullable(); // small, medium, large (computed)
            $table->boolean('is_framed')->default(false);
            $table->boolean('is_fragile')->default(false);
            $table->char('dominant_color', 7)->nullable();
            $table->string('color_family', 20)->nullable();
            $table->unsignedSmallInteger('ready_to_ship_days')->default(3);
            $table->string('status', 20)->default('draft')->index();
            $table->text('rejection_reason')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->string('perceptual_hash', 64)->nullable()->index();
            $table->boolean('has_video')->default(false);
            $table->boolean('has_3d')->default(false);
            $table->decimal('rating_avg', 3, 2)->default(0);
            $table->unsignedInteger('rating_count')->default(0);
            $table->unsignedInteger('views_count')->default(0);
            $table->unsignedInteger('sold_count')->default(0);
            $table->string('copyright_notice')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('artwork_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artwork_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20)->default('original'); // original, print
            $table->string('label');
            $table->string('sku', 60)->nullable()->unique();
            $table->decimal('price', 12, 2);
            $table->decimal('compare_at_price', 12, 2)->nullable();
            $table->unsignedInteger('stock')->default(1);
            $table->unsignedInteger('edition_size')->nullable();
            $table->unsignedInteger('editions_sold')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('artwork_material', function (Blueprint $table) {
            $table->foreignId('artwork_id')->constrained()->cascadeOnDelete();
            $table->foreignId('material_id')->constrained()->cascadeOnDelete();
            $table->primary(['artwork_id', 'material_id']);
        });

        Schema::create('artwork_tag', function (Blueprint $table) {
            $table->foreignId('artwork_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $table->primary(['artwork_id', 'tag_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('artwork_tag');
        Schema::dropIfExists('artwork_material');
        Schema::dropIfExists('artwork_variants');
        Schema::dropIfExists('artworks');
        Schema::dropIfExists('tags');

        Schema::table('materials', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn(['name_bn', 'slug']);
        });
        Schema::table('categories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
            $table->dropUnique(['slug']);
            $table->dropColumn(['name_bn', 'slug', 'type', 'icon', 'sort_order', 'is_active']);
        });
    }
};
