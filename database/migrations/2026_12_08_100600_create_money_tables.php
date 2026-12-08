<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->morphs('payable'); // order or artist_registration
            $table->string('gateway', 20); // cod, manual_bkash, manual_nagad, sslcommerz, bkash
            $table->string('transaction_id', 100)->nullable()->unique();
            $table->string('sender_number', 20)->nullable(); // manual MFS
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3)->default('BDT');
            $table->string('status', 20)->default('initiated')->index();
            $table->json('gateway_payload')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('return_id')->nullable()->constrained('returns')->nullOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('gateway_refund_id', 100)->nullable();
            $table->string('status', 20)->default('pending');
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artist_profile_id')->constrained()->restrictOnDelete();
            $table->foreignId('payout_method_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('status', 20)->default('requested')->index();
            $table->string('external_reference', 100)->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });

        // Ledger: rows are only ever added, never edited. Balance = sum(amount).
        Schema::create('artist_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artist_profile_id')->constrained()->restrictOnDelete();
            $table->string('type', 20); // sale, commission, refund, payout, adjustment
            $table->decimal('amount', 12, 2); // + credit, - debit
            $table->decimal('balance_after', 12, 2);
            $table->nullableMorphs('reference');
            $table->timestamp('available_at')->nullable(); // end of escrow
            $table->string('description')->nullable();
            $table->timestamps();
            $table->index(['artist_profile_id', 'available_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('artist_transactions');
        Schema::dropIfExists('payouts');
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('payments');
    }
};
