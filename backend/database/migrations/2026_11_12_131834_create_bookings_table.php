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
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks');
            $table->foreignId('patient_id')->constrained('patients');
            $table->foreignId('student_id')->constrained('students');
            $table->enum('status', ['pending', 'accepted', 'done', 'rejected', 'cancelled', 'expired'])->default('pending');
            $table->text('rejection_reason')->nullable();
            $table->enum('cancelled_by', ['patient', 'student'])->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamp('expires_at')->useCurrent();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();

            // Seat counts per task (config/booking.php) and the patient directory.
            $table->index(['task_id', 'status']);
            $table->index(['patient_id', 'status']);              // one active booking per patient
            $table->index(['student_id', 'status', 'created_at']); // student inbox
            $table->index(['status', 'expires_at']);               // bookings:expire
            $table->index(['patient_id', 'cancelled_by', 'cancelled_at']); // monthly cancellation count
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
