<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Academic years are data, not an enum: admins add years (e.g. a 3rd year) in the panel.
 * `code` is what the API sends and returns as `academic_year` (immutable once created).
 * 4th and 5th are reference data the app can't run without, so they are inserted here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_years', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique(); // lowercase letters, digits, underscore
            $table->string('name_ar');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $now = now();
        DB::table('academic_years')->insert([
            ['code' => '4th', 'name_ar' => 'السنة الرابعة', 'sort_order' => 4, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => '5th', 'name_ar' => 'السنة الخامسة', 'sort_order' => 5, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_years');
    }
};
