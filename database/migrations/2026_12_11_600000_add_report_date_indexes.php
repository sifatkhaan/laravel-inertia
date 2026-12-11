<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Step 6.4: the money reports pick rows by date; these indexes keep them quick as the tables grow. */
return new class extends Migration
{
    private const INDEXES = [
        'orders' => ['placed_at'],
        'payments' => ['status', 'paid_at'],
        'refunds' => ['status', 'processed_at'],
        'payouts' => ['status', 'processed_at'],
        'shipments' => ['delivered_at'],
        'artist_transactions' => ['created_at'],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $columns) {
            Schema::table($table, fn (Blueprint $t) => $t->index($columns, $this->name($table, $columns)));
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $columns) {
            Schema::table($table, fn (Blueprint $t) => $t->dropIndex($this->name($table, $columns)));
        }
    }

    private function name(string $table, array $columns): string
    {
        return $table . '_' . implode('_', $columns) . '_report_index';
    }
};
