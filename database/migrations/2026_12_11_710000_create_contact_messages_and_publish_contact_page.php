<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Messages sent from the Contact page, and that page made ready to publish (2026-12-11). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 80);
            $table->string('email', 150);
            $table->string('phone', 20)->nullable();
            $table->string('topic', 20);
            $table->text('message');
            $table->string('ip', 45)->nullable();
            $table->string('status', 10)->default('new')->index(); // new, handled
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();
        });

        // The draft asked the owner to add details first; the form now works without them, so it can go live.
        DB::table('pages')->where('slug', 'contact')->where('body', 'like', 'Add your email%')->update([
            'body' => "Questions about an order, a payment, selling with us or anything else? Write to us with the form below. We usually reply within 1–2 working days.\n\nFor an order, please give its number (it starts with ART-).",
            'body_bn' => "অর্ডার, টাকা, আমাদের সাথে বিক্রি বা অন্য কিছু নিয়ে প্রশ্ন? নিচের ফর্মে লিখুন। আমরা সাধারণত ১–২ কর্মদিবসের মধ্যে উত্তর দিই।\n\nঅর্ডার নিয়ে লিখলে অর্ডার নম্বরটা দিন (ART- দিয়ে শুরু)।",
            'is_published' => true,
            'updated_at' => now(),
        ]);
        Cache::forget('site-pages.footer');
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_messages');
    }
};
