<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MariaDB (explicit_defaults_for_timestamp off) gave these columns ON UPDATE CURRENT_TIMESTAMP: a
 * decision moved the submission date of a document, and one wrong MFA code ended the login challenge.
 * An explicit default removes it. The values already stored stay as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('verification_requests', function (Blueprint $table) {
            $table->timestamp('submitted_at')->useCurrent()->change();
        });
        Schema::table('admin_mfa_challenges', function (Blueprint $table) {
            $table->timestamp('expires_at')->useCurrent()->change();
        });
    }

    public function down(): void
    {
        // Nothing to restore: the old behaviour was a fault.
    }
};
