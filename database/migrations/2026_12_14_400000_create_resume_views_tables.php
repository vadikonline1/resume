<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Statisticile CV-ului (docs/PLAN.md §9).
     *
     * - `resume_views`: câte un rând per deschidere (pagina publică sau PDF-ul public). Fără IP brut și fără cookie:
     *   `visitor_hash` = sha256(ip + user-agent) cu un salt aleator care se schimbă zilnic, deci nu se poate lega
     *   un vizitator de la o zi la alta și nici nu se poate recupera IP-ul.
     * - `resume_view_daily`: agregatul zilnic (per CV, zi, limbă), păstrat și după ștergerea rândurilor brute vechi.
     */
    public function up(): void
    {
        Schema::create('resume_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('resume_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10)->default('page');
            $table->timestamp('viewed_at');
            $table->date('viewed_on');
            $table->string('locale', 5);
            $table->string('utm_source', 100)->nullable();
            $table->string('utm_medium', 100)->nullable();
            $table->string('utm_campaign', 100)->nullable();
            $table->string('utm_content', 100)->nullable();
            $table->string('referrer_host', 255)->nullable();
            // Legătura cu trimiterea pe email (Faza 8); cheia străină se adaugă odată cu tabelul resume_sends.
            $table->unsignedBigInteger('send_id')->nullable()->index();
            $table->char('visitor_hash', 64);
            $table->char('country', 2)->nullable();

            $table->index(['resume_id', 'viewed_on']);
            $table->index(['resume_id', 'visitor_hash', 'viewed_at']);
            $table->index('viewed_on');
        });

        Schema::create('resume_view_daily', function (Blueprint $table) {
            $table->id();
            $table->foreignId('resume_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->string('locale', 5);
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('pdf_views')->default(0);
            $table->unsignedInteger('visitors')->default(0);

            $table->unique(['resume_id', 'day', 'locale']);
            $table->index('day');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resume_view_daily');
        Schema::dropIfExists('resume_views');
    }
};
