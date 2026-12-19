<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_periods', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year_start');
            $table->unsignedSmallInteger('year_end');
            $table->string('semester', 20);
            $table->boolean('is_open')->default(false);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->unique(['year_start', 'semester']);
        });
        Schema::table('students', function (Blueprint $table) {
            $table->foreignId('academic_period_id')->nullable()->constrained('academic_periods')->restrictOnDelete();
            $table->string('semester', 20)->nullable();
        });
        Schema::create('guisis_program_mappings', function (Blueprint $table) {
            $table->id();
            $table->string('source_value')->unique();
            $table->foreignId('course_id')->constrained('courses')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guisis_program_mappings');
        Schema::table('students', function (Blueprint $table) {
            if (Schema::getConnection()->getDriverName() !== 'sqlite') {
                $table->dropForeign(['academic_period_id']);
            }
            $table->dropColumn(['academic_period_id', 'semester']);
        });
        Schema::dropIfExists('academic_periods');
    }
};
