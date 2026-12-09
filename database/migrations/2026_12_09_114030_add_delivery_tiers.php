<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Delivery by value (step 3.8): each parcel gets a tier (standard / secured / white_glove), transit insurance
 * for the higher tiers, a handover code the customer gives only after checking the artwork (kept encrypted),
 * the planned handover time for hand delivery, and the customer's "received in good condition".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->string('delivery_tier', 20)->default('standard')->after('status')->index();
            $table->decimal('insurance_fee', 12, 2)->default(0)->after('shipping_fee');
            $table->string('insurance_reference', 100)->nullable()->after('insurance_fee');
            $table->text('handover_code')->nullable()->after('tracking_number');
            $table->unsignedTinyInteger('handover_attempts')->default(0)->after('handover_code');
            $table->timestamp('handover_verified_at')->nullable()->after('handover_attempts');
            $table->timestamp('handover_at')->nullable()->after('shipped_at');
            $table->timestamp('customer_confirmed_at')->nullable()->after('delivered_at');
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('insurance_total', 12, 2)->default(0)->after('shipping_total');
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->dropIndex(['delivery_tier']);
            $table->dropColumn(['delivery_tier', 'insurance_fee', 'insurance_reference', 'handover_code', 'handover_attempts',
                'handover_verified_at', 'handover_at', 'customer_confirmed_at']);
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('insurance_total');
        });
    }
};
