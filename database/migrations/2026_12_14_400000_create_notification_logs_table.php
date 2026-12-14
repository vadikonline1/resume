<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Jurnalul notificărilor expediate (emailuri + alte canale), vizibil în /admin/notification-job.
     */
    public function up(): void
    {
        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 50)->default('mail')->index();
            $table->string('type')->nullable()->index();
            $table->string('notification_id')->nullable()->index();
            $table->nullableMorphs('notifiable');
            $table->text('from')->nullable();
            $table->text('to')->nullable();
            $table->text('cc')->nullable();
            $table->text('bcc')->nullable();
            $table->text('reply_to')->nullable();
            $table->text('subject')->nullable();
            $table->string('message_id')->nullable();
            // conținutul complet, criptat (APP_KEY) pentru că poate conține linkuri de resetare / date personale
            $table->longText('html_body')->nullable();
            $table->longText('text_body')->nullable();
            $table->longText('headers')->nullable();
            $table->longText('payload')->nullable();
            $table->json('attachments')->nullable();
            $table->timestamp('sent_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_logs');
    }
};
