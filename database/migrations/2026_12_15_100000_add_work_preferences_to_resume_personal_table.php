<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resume_personal', function (Blueprint $table) {
            // Regimul de lucru dorit (office/hybrid/remote) și disponibilitatea de relocare.
            $table->json('work_modes')->nullable()->after('nationality');
            $table->string('relocation', 20)->nullable()->after('work_modes');
        });

        Schema::table('resume_personal', function (Blueprint $table) {
            // Mai multe cetățenii, separate prin virgulă.
            $table->string('nationality', 255)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('resume_personal', function (Blueprint $table) {
            $table->dropColumn(['work_modes', 'relocation']);
        });
    }
};
