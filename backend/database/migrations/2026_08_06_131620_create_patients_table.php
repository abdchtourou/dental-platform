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
        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->string('full_name');
            $table->smallInteger('age');
            $table->enum('gender', ['male', 'female']);
            $table->string('phone');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('city');
            $table->text('other_conditions_note')->nullable();
            $table->timestamp('booking_blocked_until')->nullable();
            // Set the first time the patient submits the medical form (mandatory before booking).
            $table->timestamp('medical_profile_completed_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('patients');
    }
};
