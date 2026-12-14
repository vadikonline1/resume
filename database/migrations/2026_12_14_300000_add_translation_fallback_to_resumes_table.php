<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ce se afișează pentru un câmp netradus (docs/PLAN.md §7): „default” = textul din limba principală,
     * „hide” = câmpul nu apare în varianta în altă limbă.
     */
    public function up(): void
    {
        Schema::table('resumes', function (Blueprint $table) {
            $table->string('translation_fallback', 10)->default('default')->after('enabled_locales');
        });
    }

    public function down(): void
    {
        Schema::table('resumes', function (Blueprint $table) {
            $table->dropColumn('translation_fallback');
        });
    }
};
