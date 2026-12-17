<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Cronologia aplicărilor: candidatura pe platformă (job_applications) și trimiterea CV-ului pe email (resume_sends)
     * primesc un statut al companiei și un jurnal de evenimente (aplicat, trimis, deschis, răspuns, fără răspuns).
     */
    public function up(): void
    {
        Schema::table('job_applications', function (Blueprint $table) {
            // Atribuirea deschiderilor CV-ului din linkul companiei (utm_content), ca în trimiterile pe email.
            $table->string('tracking_token', 64)->nullable()->unique();
            $table->string('status', 20)->default('pending');
            $table->timestamp('status_changed_at')->nullable();
        });

        // Candidaturile existente primesc token de urmărire (cele noi îl primesc din model).
        DB::table('job_applications')->select('id')->orderBy('id')->get()->each(function ($row) {
            DB::table('job_applications')->where('id', $row->id)->update(['tracking_token' => Str::random(64)]);
        });

        Schema::table('resume_sends', function (Blueprint $table) {
            // Răspunsul companiei din email: null = încă niciun răspuns; pending | accepted | rejected | no_response.
            $table->string('response', 20)->nullable();
            $table->timestamp('responded_at')->nullable();
        });

        Schema::create('application_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('job_application_id')->nullable()->constrained('job_applications')->cascadeOnDelete();
            $table->foreignId('resume_send_id')->nullable()->constrained('resume_sends')->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('status', 20)->nullable();
            $table->string('actor', 255)->nullable();
            $table->timestamp('occurred_at');

            $table->index(['user_id', 'occurred_at']);
            $table->index(['job_application_id', 'occurred_at']);
            $table->index(['resume_send_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_events');

        Schema::table('resume_sends', function (Blueprint $table) {
            $table->dropColumn(['response', 'responded_at']);
        });

        Schema::table('job_applications', function (Blueprint $table) {
            $table->dropUnique(['tracking_token']);
            $table->dropColumn(['tracking_token', 'status', 'status_changed_at']);
        });
    }
};
