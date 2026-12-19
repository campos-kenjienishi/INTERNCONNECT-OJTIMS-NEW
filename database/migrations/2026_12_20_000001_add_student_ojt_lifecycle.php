<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->string('ojt_status', 20)->default('ongoing')->index();
            $table->unsignedSmallInteger('ojt_period_start')->nullable();
            $table->unsignedSmallInteger('ojt_period_end')->nullable();
            $table->string('ojt_semester', 20)->nullable();
            $table->timestamp('ojt_completed_at')->nullable();
            $table->unsignedBigInteger('ojt_completed_by')->nullable();
        });
        $hasSemester = Schema::hasColumn('students', 'semester');
        DB::table('students')->orderBy('id')->chunkById(200, function ($students) use ($hasSemester) {
            foreach ($students as $student) {
                $start = (string) $student->school_year_start;
                $end = (string) $student->school_year_end;
                $valid = preg_match('/^\d{4}$/', $start) && preg_match('/^\d{4}$/', $end)
                    && (int) $start >= 2000 && (int) $start <= 2200 && (int) $end === (int) $start + 1;
                DB::table('students')->where('id', $student->id)->update([
                    'ojt_period_start' => $valid ? (int) $start : null,
                    'ojt_period_end' => $valid ? (int) $end : null,
                    'ojt_semester' => $hasSemester ? $student->semester : null,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropIndex(['ojt_status']);
            $table->dropColumn(['ojt_status', 'ojt_period_start', 'ojt_period_end', 'ojt_semester', 'ojt_completed_at', 'ojt_completed_by']);
        });
    }
};
