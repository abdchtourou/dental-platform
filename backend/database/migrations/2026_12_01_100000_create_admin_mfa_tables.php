<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One-time recovery codes: only an HMAC of each code is stored.
        Schema::create('admin_mfa_recovery_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->constrained('admins');
            $table->char('code_hash', 64)->unique();
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });

        // Second login step: a short-lived, single-use challenge (only its SHA-256 is stored).
        Schema::create('admin_mfa_challenges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->constrained('admins');
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->unsignedSmallInteger('failed_attempts')->default(0);
            $table->timestamp('locked_at')->nullable();
            $table->timestamp('used_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_mfa_challenges');
        Schema::dropIfExists('admin_mfa_recovery_codes');
    }
};
