<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NID check (step 1.3). The NID number and date of birth are encrypted; the card photos are
 * stored encrypted on the private "kyc" disk (paths in `documents`). Last 4 digits and a keyed
 * hash sit beside the number for display and for spotting one NID on two accounts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('artist_verifications', function (Blueprint $table) {
            $table->string('name_on_nid', 100)->nullable()->after('nid_number');
            $table->text('date_of_birth')->nullable()->after('name_on_nid'); // encrypted
            $table->string('nid_last4', 4)->nullable()->after('date_of_birth');
            $table->string('nid_fingerprint', 64)->nullable()->after('nid_last4')->index();
            $table->json('documents')->nullable()->after('nid_fingerprint');
            $table->unique('artist_profile_id');
        });
    }

    public function down(): void
    {
        Schema::table('artist_verifications', function (Blueprint $table) {
            $table->dropUnique(['artist_profile_id']);
            $table->dropIndex(['nid_fingerprint']);
            $table->dropColumn(['name_on_nid', 'date_of_birth', 'nid_last4', 'nid_fingerprint', 'documents']);
        });
    }
};
