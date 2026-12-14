<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Trimiterea CV-ului pe email (docs/PLAN.md §8).
     *
     * - `resume_sends`: câte un rând per destinatar. `tracking_token` e linkul /t/{token} din email; el leagă
     *   deschiderile de trimitere (resume_views.send_id). Emailul complet e păstrat doar pentru proprietar.
     * - `email_suppressions`: adresele care s-au dezabonat (nu mai primesc CV-uri de la nimeni pe platformă).
     */
    public function up(): void
    {
        Schema::create('resume_sends', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('resume_id')->constrained()->cascadeOnDelete();
            $table->string('recipient_email');
            $table->string('recipient_domain');
            $table->string('subject', 150);
            $table->text('message')->nullable();
            $table->string('locale', 5);
            $table->boolean('attach_pdf')->default(false);
            $table->char('tracking_token', 64)->unique();
            $table->string('status', 12)->default('queued');
            $table->string('error', 40)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'recipient_email', 'created_at']);
            $table->index(['user_id', 'created_at']);
            $table->index(['resume_id', 'created_at']);
        });

        Schema::create('email_suppressions', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('reason', 20)->default('unsubscribed');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::table('resume_views', function (Blueprint $table) {
            $table->foreign('send_id')->references('id')->on('resume_sends')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('resume_views', function (Blueprint $table) {
            $table->dropForeign(['send_id']);
        });

        Schema::dropIfExists('email_suppressions');
        Schema::dropIfExists('resume_sends');
    }
};
