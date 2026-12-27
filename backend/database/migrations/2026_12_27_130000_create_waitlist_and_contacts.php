<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Waiting list of the patients and the team's «بحاجة تواصل» list. Rules: docs/waitlist_rules.md. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', fn (Blueprint $table) => $table->timestamp('whatsapp_consent_at')->nullable());

        Schema::create('waitlist_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->string('task_name');
            $table->string('city')->nullable();                                       // null = any city
            $table->foreignId('university_id')->nullable()->constrained('universities'); // null = any university
            $table->boolean('priority')->default(false);
            // The rejected / unanswered booking that gave the place at the front: usable once.
            $table->foreignId('from_booking_id')->nullable()->unique()->constrained('bookings')->cascadeOnDelete();
            $table->foreignId('excluded_student_id')->nullable()->constrained('students');
            $table->string('status', 20)->default('waiting');
            $table->foreignId('task_id')->nullable()->constrained('tasks')->nullOnDelete(); // the offered seat
            $table->timestamp('offered_at')->nullable();
            $table->timestamp('contacted_at')->nullable();
            $table->timestamp('offer_expires_at')->nullable();
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->nullOnDelete();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'task_name', 'priority']);
            $table->index(['task_id', 'status']);
        });

        Schema::create('contact_tasks', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 30);
            $table->string('status', 20)->default('open');
            $table->foreignId('patient_id')->nullable()->constrained('patients')->cascadeOnDelete();
            $table->foreignId('student_id')->nullable()->constrained('students')->cascadeOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->cascadeOnDelete();
            $table->foreignId('waitlist_entry_id')->nullable()->constrained('waitlist_entries')->cascadeOnDelete();
            $table->timestamp('done_at')->nullable();
            $table->foreignId('done_by')->nullable()->constrained('admins');
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_tasks');
        Schema::dropIfExists('waitlist_entries');
        Schema::table('patients', fn (Blueprint $table) => $table->dropColumn('whatsapp_consent_at'));
    }
};
