<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artwork_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->string('title')->nullable();
            $table->text('body')->nullable();
            $table->string('status', 20)->default('pending')->index(); // pending, approved, hidden
            $table->text('artist_reply')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->timestamps();
        });

        Schema::create('copyright_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artwork_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reporter_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reporter_name');
            $table->string('reporter_email');
            $table->text('claim');
            $table->string('evidence_url')->nullable();
            $table->string('status', 20)->default('open')->index();
            $table->text('resolution_note')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_item_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('code', 40)->unique();
            $table->timestamp('issued_at');
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('value')->nullable();
            $table->timestamps();
        });

        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('title_bn')->nullable();
            $table->string('subtitle')->nullable();
            $table->string('subtitle_bn')->nullable();
            $table->string('image')->nullable();
            $table->string('link_url')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
        });

        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique(); // about, terms, privacy, refund-policy, packaging-guide
            $table->string('title');
            $table->string('title_bn')->nullable();
            $table->longText('body')->nullable();
            $table->longText('body_bn')->nullable();
            $table->boolean('is_published')->default(false);
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        $now = now();
        $defaults = [
            'commission.minimum_rate' => 15,     // percent; no artist can go below this
            'commission.default_rate' => 15,     // percent; used when an artist has no agreed rate
            'registration.fee' => 1000,          // BDT, one-time
            'registration.require_payment' => false, // pay later until a gateway is live
            'locale.default' => 'bn',
            'locale.available' => ['bn', 'en'],
            'order.escrow_days' => 7,            // after delivery, before money is withdrawable
            'order.return_window_days' => 7,
            'order.confirm_hours' => 48,         // artist must confirm within this time
            'order.cod_max_amount' => 10000,     // COD only below this order total
            'order.gift_wrap_fee' => 100,
            'payout.minimum_amount' => 500,
            'payment.manual_bkash_number' => null,
            'payment.manual_nagad_number' => null,
        ];
        DB::table('settings')->insert(array_map(fn ($key, $value) => [
            'key' => $key, 'value' => json_encode($value), 'created_at' => $now, 'updated_at' => $now,
        ], array_keys($defaults), $defaults));
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('pages');
        Schema::dropIfExists('banners');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('certificates');
        Schema::dropIfExists('copyright_reports');
        Schema::dropIfExists('reviews');
    }
};
