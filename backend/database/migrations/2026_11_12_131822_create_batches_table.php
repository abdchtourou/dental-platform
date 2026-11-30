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
        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->foreignId('university_id')->constrained('universities');
            $table->foreignId('tier_id')->constrained('card_tiers');
            $table->foreignId('office_id')->nullable()->constrained('offices');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('serial_start');
            $table->enum('state', ['pending_approval', 'generating', 'generated', 'printed', 'delivered', 'disabled']);
            $table->timestamp('exported_at')->nullable();
            $table->timestamp('export_downloaded_at')->nullable(); // one-time download guard
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('disabled_at')->nullable();
            $table->foreignId('created_by')->constrained('admins');
            $table->foreignId('approved_by')->nullable()->constrained('admins');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('batches');
    }
};
