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
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students');
            $table->foreignId('course_id')->nullable()->constrained('courses');
            $table->enum('source', ['card', 'manual']);
            $table->foreignId('card_id')->nullable()->constrained('cards');
            $table->string('manual_reason')->nullable();
            $table->string('ticket_ref')->nullable();
            $table->timestamp('expires_at');
            $table->boolean('held')->default(false);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index('expires_at');
            $table->index(['student_id', 'course_id']); // "one subscription per course" check
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
