<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An advance for custom artworks (2026-12-11). The money itself is a row in `payments` (payable = the request),
 * checked by the team like an order payment, and moved onto the order when the finished piece is bought.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commission_requests', function (Blueprint $table) {
            $table->decimal('deposit_amount', 12, 2)->nullable()->after('quote_expires_at');
            $table->timestamp('deposit_due_by')->nullable()->after('deposit_amount');
            $table->timestamp('deposit_paid_at')->nullable()->after('deposit_due_by');
            // null while unpaid or still with the request; then applied (to an order), refund_due, refunded or kept (by the artist).
            $table->string('deposit_outcome', 12)->nullable()->index()->after('deposit_paid_at');
            $table->string('deposit_refund_reference', 100)->nullable()->after('deposit_outcome');
            $table->timestamp('deposit_settled_at')->nullable()->after('deposit_refund_reference');
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('deposit_total', 12, 2)->default(0)->after('discount_total');
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('deposit_total'));
        Schema::table('commission_requests', fn (Blueprint $table) => $table->dropColumn([
            'deposit_amount', 'deposit_due_by', 'deposit_paid_at', 'deposit_outcome', 'deposit_refund_reference', 'deposit_settled_at',
        ]));
    }
};
