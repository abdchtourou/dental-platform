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
        Schema::create('verification_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students');
            $table->string('document_type');
            $table->string('document_path'); // path on the private `documents` disk, never a public URL
            $table->timestamp('submitted_at');
            $table->foreignId('decided_by')->nullable()->constrained('admins');
            $table->timestamp('decided_at')->nullable();
            $table->enum('decision', ['approved', 'rejected'])->nullable();
            $table->string('reason')->nullable();
            $table->timestamps();

            $table->index(['decision', 'submitted_at']); // pending queue, oldest first
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('verification_requests');
    }
};
