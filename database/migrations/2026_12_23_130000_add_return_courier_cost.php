<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What we paid the courier to bring a returned artwork back; it lowers what we kept in the reports.
        Schema::table('returns', fn (Blueprint $table) => $table->decimal('return_courier_cost', 10, 2)->nullable()->after('refund_amount'));
    }

    public function down(): void
    {
        Schema::table('returns', fn (Blueprint $table) => $table->dropColumn('return_courier_cost'));
    }
};
