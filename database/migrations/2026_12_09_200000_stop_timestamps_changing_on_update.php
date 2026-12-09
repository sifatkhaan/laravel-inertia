<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * On MySQL/MariaDB without explicit_defaults_for_timestamp, the first required TIMESTAMP column of a table silently
 * gets "ON UPDATE CURRENT_TIMESTAMP": any later update of the row overwrites it with the current time. That would
 * change when a certificate was issued or an agreement accepted, a customer's requested viewing time, or an offer's
 * deadline. Give each an explicit default instead, which turns the auto-update off and keeps the column required.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'certificates' => 'issued_at',
        'agreement_acceptances' => 'accepted_at',
        'offers' => 'expires_at',
        'viewing_appointments' => 'preferred_at',
    ];

    public function up(): void
    {
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        foreach (self::COLUMNS as $table => $column) {
            if (Schema::hasColumn($table, $column)) {
                DB::statement("ALTER TABLE `{$table}` MODIFY `{$column}` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP");
            }
        }
    }

    public function down(): void
    {
        // Nothing to undo: the auto-update was never wanted.
    }
};
