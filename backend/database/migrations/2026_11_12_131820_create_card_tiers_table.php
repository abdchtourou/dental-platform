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
        Schema::create('card_tiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('university_id')->constrained('universities');
            $table->string('name');
            $table->smallInteger('course_count');
            $table->unsignedBigInteger('price');
            $table->unsignedBigInteger('office_commission');
            $table->smallInteger('validity_days');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('card_tiers');
    }
};
