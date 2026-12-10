<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Returns and refunds (step 4.3). One return per order line; the customer's bKash/Nagad number for the
 * refund is stored encrypted. A refund records the transaction ID of the money sent back, unique across
 * refunds, and either the return it belongs to or the cancelled parcel it pays back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('returns', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('order_item_id')->constrained()->nullOnDelete();
            $table->string('refund_to_type', 10)->nullable()->after('details');
            $table->text('refund_to_number')->nullable()->after('refund_to_type'); // encrypted
            $table->boolean('needs_return')->default(true)->after('refund_amount');
            $table->text('decision_note')->nullable()->after('needs_return');
            $table->timestamp('received_at')->nullable()->after('decision_note');
            $table->unique('order_item_id');
        });

        Schema::table('refunds', function (Blueprint $table) {
            $table->foreignId('shipment_id')->nullable()->after('return_id')->constrained()->nullOnDelete();
            $table->string('refund_to_type', 10)->nullable()->after('amount');
            $table->text('refund_to_number')->nullable()->after('refund_to_type'); // encrypted
            $table->unique('gateway_refund_id');
            $table->unique('shipment_id');
        });
    }

    public function down(): void
    {
        Schema::table('refunds', function (Blueprint $table) {
            $table->dropUnique(['shipment_id']);
            $table->dropUnique(['gateway_refund_id']);
            $table->dropConstrainedForeignId('shipment_id');
            $table->dropColumn(['refund_to_type', 'refund_to_number']);
        });

        Schema::table('returns', function (Blueprint $table) {
            // The foreign key keeps using the unique index, so a plain index takes its place first.
            $table->index('order_item_id');
            $table->dropUnique(['order_item_id']);
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn(['refund_to_type', 'refund_to_number', 'needs_return', 'decision_note', 'received_at']);
        });
    }
};
