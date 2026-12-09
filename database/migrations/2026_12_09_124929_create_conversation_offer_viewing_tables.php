<?php

use App\Support\RolesAndPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Talking and dealing inside the platform (step 3.9, plan part 14.2):
 *  - conversations and messages between a customer and an artist; phone numbers, emails, links and
 *    "send money to" are hidden in what the other side sees (the original is kept for the team only);
 *  - price offers on an artwork, which the artist accepts or declines; an accepted one is bought at that price;
 *  - viewing appointments, so a customer can see the work in person, booked here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('artist_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('artwork_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamp('customer_read_at')->nullable();
            $table->timestamp('artist_read_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'artist_profile_id']);
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->text('body');            // what was typed; only the team sees it, for flagged messages
            $table->text('masked_body');     // what the other side sees
            $table->boolean('was_flagged')->default(false)->index();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artwork_variant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('artist_profile_id')->constrained()->cascadeOnDelete();
            $table->decimal('list_price', 12, 2);
            $table->decimal('amount', 12, 2);
            $table->string('status', 20)->default('pending')->index(); // pending, accepted, rejected, withdrawn, expired, used
            $table->string('note', 500)->nullable();
            $table->timestamp('expires_at')->useCurrent()->index();
            $table->timestamp('responded_at')->nullable();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'artwork_variant_id', 'status']);
        });

        Schema::table('cart_items', function (Blueprint $table) {
            $table->foreignId('offer_id')->nullable()->after('artwork_variant_id')->constrained()->nullOnDelete();
        });
        Schema::table('order_items', function (Blueprint $table) {
            $table->foreignId('offer_id')->nullable()->after('artwork_variant_id')->constrained()->nullOnDelete();
        });

        Schema::create('viewing_appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artwork_id')->constrained()->cascadeOnDelete();
            $table->foreignId('artist_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('preferred_at')->useCurrent();
            $table->string('note', 500)->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->string('place', 300)->nullable(); // set by the artist; shown to the customer once confirmed
            $table->string('status', 20)->default('requested')->index(); // requested, confirmed, declined, cancelled
            $table->string('reply', 500)->nullable();
            $table->timestamps();
        });

        Schema::table('artworks', function (Blueprint $table) {
            $table->timestamp('sold_elsewhere_at')->nullable();
        });
        Schema::table('users', function (Blueprint $table) {
            // How many times this person tried to share contact details or take payment outside.
            $table->unsignedSmallInteger('contact_flags')->default(0);
        });

        RolesAndPermissions::sync(); // adds "moderate messages"
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('contact_flags'));
        Schema::table('artworks', fn (Blueprint $table) => $table->dropColumn('sold_elsewhere_at'));
        Schema::dropIfExists('viewing_appointments');
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('offer_id');
        });
        Schema::table('cart_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('offer_id');
        });
        Schema::dropIfExists('offers');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
    }
};
