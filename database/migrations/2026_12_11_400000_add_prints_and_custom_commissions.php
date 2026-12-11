<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Step 5.5: numbered prints, and custom artworks that a customer asks an artist to make.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The number of a limited-edition print ("3" of 20), given when the order is placed.
        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedInteger('edition_number')->nullable()->after('quantity');
        });

        Schema::table('artist_profiles', function (Blueprint $table) {
            $table->boolean('accepts_commissions')->default(false)->after('auto_payout');
            $table->unsignedInteger('commission_min_price')->nullable()->after('accepts_commissions');
            $table->string('commission_note', 300)->nullable()->after('commission_min_price');
        });

        // A finished custom piece is for one customer only: hidden from the shop, buyable only by them.
        Schema::table('artworks', function (Blueprint $table) {
            $table->foreignId('reserved_for_user_id')->nullable()->after('artist_profile_id')->constrained('users')->nullOnDelete();
        });

        Schema::create('commission_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('artist_profile_id')->constrained()->cascadeOnDelete();
            $table->text('brief');
            $table->string('size', 100)->nullable();
            $table->string('medium', 100)->nullable();
            $table->unsignedInteger('budget');
            $table->date('wanted_by')->nullable();
            // requested → quoted → accepted → making → ready; or declined / cancelled / expired.
            $table->string('status', 20)->default('requested')->index();
            $table->decimal('quote_price', 12, 2)->nullable();
            $table->unsignedSmallInteger('quote_days')->nullable();
            $table->string('artist_note', 500)->nullable();
            $table->timestamp('quote_expires_at')->nullable();
            $table->foreignId('artwork_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
            $table->index(['artist_profile_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_requests');
        Schema::table('artworks', fn (Blueprint $table) => $table->dropConstrainedForeignId('reserved_for_user_id'));
        Schema::table('artist_profiles', fn (Blueprint $table) => $table->dropColumn(['accepts_commissions', 'commission_min_price', 'commission_note']));
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('edition_number'));
    }
};
