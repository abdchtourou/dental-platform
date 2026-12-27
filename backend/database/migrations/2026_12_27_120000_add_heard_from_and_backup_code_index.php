<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // «كيف عرفت عن سين؟» at sign-up. Optional; the values are in config/signup.php.
        Schema::table('students', fn (Blueprint $table) => $table->string('heard_from', 30)->nullable());
        Schema::table('patients', fn (Blueprint $table) => $table->string('heard_from', 30)->nullable());
        // A typed card is found by its secret code alone.
        Schema::table('cards', fn (Blueprint $table) => $table->index('backup_code_hash'));
    }

    public function down(): void
    {
        Schema::table('cards', fn (Blueprint $table) => $table->dropIndex(['backup_code_hash']));
        Schema::table('patients', fn (Blueprint $table) => $table->dropColumn('heard_from'));
        Schema::table('students', fn (Blueprint $table) => $table->dropColumn('heard_from'));
    }
};
