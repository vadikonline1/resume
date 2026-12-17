<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rolul „recrutor”: pagina publică (cu insignă) și mesajele primite de la persoane.
     */
    public function up(): void
    {
        Schema::create('recruiter_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('slug', 80)->unique();
            $table->string('headline', 190)->nullable();
            $table->text('bio')->nullable();
            $table->json('contacts')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('recruiter_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recruiter_id')->constrained('users')->cascadeOnDelete();
            $table->string('sender_name', 100);
            $table->string('sender_email', 190);
            $table->text('body');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['recruiter_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recruiter_messages');
        Schema::dropIfExists('recruiter_profiles');
    }
};
