<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_posts', function (Blueprint $table) {
            $table->string('category', 30)->nullable();
        });

        Schema::table('resumes', function (Blueprint $table) {
            $table->string('category', 30)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('job_posts', function (Blueprint $table) {
            $table->dropColumn('category');
        });

        Schema::table('resumes', function (Blueprint $table) {
            $table->dropColumn('category');
        });
    }
};
