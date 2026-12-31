<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Contactul direct companie–candidat (docs/PLAN.md §14A): acordul ca firmele să găsească CV-ul,
     * candidaturile nevăzute încă de companie și conversațiile de pe platformă.
     */
    public function up(): void
    {
        Schema::table('resumes', function (Blueprint $table) {
            // Implicit nu: persoana alege explicit să apară în căutarea companiilor.
            $table->boolean('visible_to_companies')->default(false)->index();
        });

        Schema::table('job_applications', function (Blueprint $table) {
            // Când a văzut compania prima dată candidatura în listă (null = nouă).
            $table->timestamp('seen_at')->nullable();
        });

        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('blocked_at')->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();

            // O singură conversație între o companie și un candidat, indiferent de câte anunțuri discută.
            $table->unique(['company_id', 'user_id']);
            $table->index(['user_id', 'last_message_at']);
            $table->index(['company_id', 'last_message_at']);
        });

        Schema::create('conversation_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('job_application_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('from_company');
            $table->text('body');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'from_company', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversation_messages');
        Schema::dropIfExists('conversations');

        Schema::table('job_applications', function (Blueprint $table) {
            $table->dropColumn('seen_at');
        });

        Schema::table('resumes', function (Blueprint $table) {
            $table->dropIndex(['visible_to_companies']);
            $table->dropColumn('visible_to_companies');
        });
    }
};
