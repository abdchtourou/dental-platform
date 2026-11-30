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
        Schema::create('universities', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('city');
            $table->string('logo_url')->nullable();
            $table->string('prefix', 4)->unique();
            $table->boolean('prefix_locked')->default(false);
            $table->unsignedBigInteger('next_serial')->default(1);
            $table->smallInteger('default_validity_days')->default(180);
            $table->boolean('accepts_activation')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('universities');
    }
};
