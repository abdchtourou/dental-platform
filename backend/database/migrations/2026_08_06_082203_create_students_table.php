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
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->string('full_name');
            $table->string('university_number');
            $table->foreignId('university_id')->constrained('universities');
            $table->foreignId('academic_year_id')->constrained('academic_years'); // API: academic_year = the year's code
            $table->string('phone');
            $table->string('email')->unique();
            $table->string('password');
            $table->enum('eligibility_status', ['pending', 'verified', 'rejected'])->default('pending');
            $table->string('rejection_reason')->nullable();
            $table->string('device_id')->nullable();
            $table->smallInteger('failed_attempts')->default(0);
            $table->timestamp('frozen_until')->nullable();
            $table->boolean('card_visibility')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('students');
    }
};
