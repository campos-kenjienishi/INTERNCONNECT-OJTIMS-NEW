<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_year_rollovers', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('from_year_start');
            $table->unsignedSmallInteger('to_year_start');
            $table->string('semester', 20);
            $table->unsignedBigInteger('coordinator_user_id')->nullable();
            $table->unsignedInteger('archived_class_count')->default(0);
            $table->unsignedInteger('unlinked_moa_count')->default(0);
            $table->json('snapshot');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_year_rollovers');
    }
};
