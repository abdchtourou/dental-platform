<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Academic terms, and the free course: one per student per term, open until the term ends.
 * The unique index is what makes "one per term" hold for two requests at the same moment
 * (term_id is null for card and manual subscriptions, and nulls never collide).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('terms', function (Blueprint $table) {
            $table->id();
            $table->string('name_ar', 100);
            $table->date('starts_on'); // calendar days in booking.business_timezone, both included
            $table->date('ends_on');
            $table->timestamps();

            $table->index(['starts_on', 'ends_on']);
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            // MariaDB (explicit_defaults_for_timestamp off) created this column with ON UPDATE
            // CURRENT_TIMESTAMP: choosing a course made the subscription expire at that moment.
            // An explicit default removes it. The values already stored stay as they are.
            $table->timestamp('expires_at')->useCurrent()->change();
            $table->enum('source', ['card', 'manual', 'free'])->change();
            $table->foreignId('term_id')->nullable()->constrained('terms');
            $table->unique(['student_id', 'term_id']);
        });
    }

    public function down(): void
    {
        // Free courses can hold tasks and bookings: never drop them silently.
        if (DB::table('subscriptions')->where('source', 'free')->exists()) {
            throw new RuntimeException('Free-course subscriptions exist; this migration cannot be rolled back.');
        }

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropForeign(['term_id']);
            $table->index('student_id', 'subscriptions_student_id_foreign'); // the foreign key needs an index
            $table->dropUnique(['student_id', 'term_id']);
            $table->dropColumn('term_id');
            $table->enum('source', ['card', 'manual'])->change();
        });
        Schema::dropIfExists('terms');
    }
};
