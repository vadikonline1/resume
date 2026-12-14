<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Culoarea de accent aleasă pentru șablon (doar valorile permise din config/resume_templates.php).
     */
    public function up(): void
    {
        Schema::table('resumes', function (Blueprint $table) {
            $table->string('template_color', 7)->nullable()->after('template_key');
        });
    }

    public function down(): void
    {
        Schema::table('resumes', function (Blueprint $table) {
            $table->dropColumn('template_color');
        });
    }
};
