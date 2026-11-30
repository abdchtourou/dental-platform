<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Stores the first successful response for an Idempotency-Key so a retried
     * request (double click, network retry) replays it instead of acting twice.
     */
    public function up(): void
    {
        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->id();
            // Who sent the key: guard name (admin | patient | student) + user id. Keys are scoped per user.
            $table->string('owner_type', 20);
            $table->unsignedBigInteger('owner_id');
            $table->string('key', 100);
            $table->string('method', 10);
            $table->string('path');
            $table->char('request_hash', 64);
            $table->unsignedSmallInteger('status_code')->nullable(); // null = request still in progress
            $table->longText('response_body')->nullable();
            $table->timestamps();

            $table->unique(['owner_type', 'owner_id', 'key']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
    }
};
