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
        Schema::create('fraud_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->foreignId('student_id')->nullable()->constrained('students');
            $table->string('subject')->nullable(); // de-duplication key: student:ID, device:ID or serial:PFX-NNNNNN
            $table->string('severity');
            $table->text('details');
            $table->json('meta')->nullable(); // numbers behind `details` (failures, window, frozen_until…) for client-side text
            $table->string('auto_action')->nullable();
            $table->enum('status', ['open', 'reviewed'])->default('open');
            $table->foreignId('reviewed_by')->nullable()->constrained('admins');
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['type', 'subject', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fraud_alerts');
    }
};
