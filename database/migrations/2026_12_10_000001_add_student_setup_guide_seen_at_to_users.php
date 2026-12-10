<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('student_setup_guide_seen_at')->nullable();
        });

        if (Schema::hasColumn('users', 'last_login_at')) {
            DB::table('users')->where('role', 0)->whereNotNull('last_login_at')
                ->update(['student_setup_guide_seen_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('student_setup_guide_seen_at');
        });
    }
};
