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
        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->constrained('offices');
            $table->enum('type', ['delivery', 'activation', 'payment', 'adjustment']);
            $table->bigInteger('amount');
            $table->string('ref')->nullable();
            $table->string('receipt_no', 50)->nullable()->unique(); // payments only; unique across all payments
            $table->string('note')->nullable();                     // adjustment reason
            $table->foreignId('created_by')->nullable()->constrained('admins');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
    }
};
