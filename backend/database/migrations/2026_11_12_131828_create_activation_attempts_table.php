<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('activation_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students');
            $table->foreignId('card_id')->nullable()->constrained('cards');
            $table->string('serial_input');
            $table->enum('method', ['qr', 'manual']);
            $table->boolean('success');
            $table->string('failure_code')->nullable();
            $table->boolean('counted')->default(false); // counts toward the 5-failure freeze
            $table->string('device_id')->nullable();
            $table->string('platform', 16)->nullable(); // android | ios, sent by the app (optional)
            $table->string('ip')->nullable();
            $table->timestamps();

            $table->index(['device_id', 'created_at']);
            $table->index('created_at'); // activation log: newest first / date range across all devices
            $table->index(['student_id', 'created_at']);  // per-student failure window
            $table->index(['serial_input', 'created_at']); // per-card manual block, same card across accounts
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('activation_attempts');
    }
};
