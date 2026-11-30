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
        Schema::create('cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('batches');
            $table->unsignedBigInteger('serial_no');
            $table->string('serial')->unique();
            $table->string('activation_code_hash');
            $table->string('backup_code_hash');
            $table->foreignId('activated_by')->nullable()->constrained('students');
            $table->timestamp('activated_at')->nullable();
            $table->enum('activation_method', ['qr', 'manual'])->nullable();
            $table->timestamps();

            $table->unique(['batch_id', 'serial_no']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cards');
    }
};
