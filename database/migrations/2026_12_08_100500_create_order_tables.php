<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique(); // ART-2612-00042
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email')->nullable();
            $table->string('phone', 20);
            $table->string('status', 20)->default('pending')->index();
            $table->string('payment_status', 20)->default('unpaid')->index();
            $table->string('payment_method', 20); // cod, manual_bkash, manual_nagad, gateway
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('subtotal', 12, 2);
            $table->decimal('discount_total', 12, 2)->default(0);
            $table->decimal('shipping_total', 12, 2)->default(0);
            $table->decimal('gift_wrap_total', 12, 2)->default(0);
            $table->decimal('grand_total', 12, 2);
            $table->json('shipping_address');
            $table->json('billing_address')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('placed_at')->nullable();
            $table->timestamps();
        });

        // One shipment per artist in an order.
        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('artist_profile_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('pending')->index();
            $table->string('courier', 20)->nullable(); // steadfast, pathao, manual
            $table->string('consignment_id', 60)->nullable();
            $table->string('tracking_number', 60)->nullable();
            $table->decimal('declared_value', 12, 2)->default(0);
            $table->boolean('is_fragile')->default(false);
            $table->decimal('packaging_fee', 12, 2)->default(0);
            $table->decimal('shipping_fee', 12, 2)->default(0);
            $table->timestamp('confirm_by')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('packed_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->timestamps();
            $table->unique(['order_id', 'artist_profile_id']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shipment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('artwork_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('artist_profile_id')->constrained()->restrictOnDelete();
            $table->string('title'); // snapshot
            $table->decimal('unit_price', 12, 2);
            $table->unsignedInteger('quantity');
            $table->decimal('line_total', 12, 2);
            $table->decimal('gift_wrap_fee', 12, 2)->default(0);
            $table->decimal('commission_rate', 5, 2); // snapshot at sale time
            $table->decimal('commission_amount', 12, 2);
            $table->decimal('artist_earning', 12, 2);
            $table->timestamps();
        });

        Schema::create('order_status_histories', function (Blueprint $table) {
            $table->id();
            $table->morphs('statusable'); // order or shipment
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->text('note')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->string('reason', 40); // damaged, not_as_described, other
            $table->text('details')->nullable();
            $table->string('status', 20)->default('requested')->index();
            $table->decimal('refund_amount', 12, 2)->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('shipping_rates', function (Blueprint $table) {
            $table->id();
            $table->string('zone', 20); // inside_dhaka, outside_dhaka
            $table->decimal('min_weight', 8, 2)->default(0);
            $table->decimal('max_weight', 8, 2)->nullable();
            $table->decimal('fee', 12, 2);
            $table->decimal('fragile_surcharge', 12, 2)->default(0);
            $table->timestamps();
        });

        $now = now();
        DB::table('shipping_rates')->insert([
            ['zone' => 'inside_dhaka', 'min_weight' => 0, 'max_weight' => 1, 'fee' => 70, 'fragile_surcharge' => 150, 'created_at' => $now, 'updated_at' => $now],
            ['zone' => 'inside_dhaka', 'min_weight' => 1, 'max_weight' => null, 'fee' => 120, 'fragile_surcharge' => 250, 'created_at' => $now, 'updated_at' => $now],
            ['zone' => 'outside_dhaka', 'min_weight' => 0, 'max_weight' => 1, 'fee' => 130, 'fragile_surcharge' => 200, 'created_at' => $now, 'updated_at' => $now],
            ['zone' => 'outside_dhaka', 'min_weight' => 1, 'max_weight' => null, 'fee' => 180, 'fragile_surcharge' => 300, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('shipping_rates');
        Schema::dropIfExists('returns');
        Schema::dropIfExists('order_status_histories');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('shipments');
        Schema::dropIfExists('orders');
    }
};
