<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Setările AI ale unui utilizator: cheia proprie (criptată) sau, dacă lipsește, agentul platformei.
        Schema::create('ai_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('provider', 20)->nullable();
            $table->string('model', 120)->nullable();
            $table->text('api_key')->nullable();
            $table->timestamp('consent_at')->nullable();
            $table->timestamp('last_tested_at')->nullable();
            $table->boolean('last_test_ok')->nullable();
            $table->timestamps();
        });

        // Fiecare apel AI contorizat: sursa (propria cheie sau platforma), scopul și tokenii.
        Schema::create('ai_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('source', 10);
            $table->string('purpose', 20);
            $table->string('provider', 20);
            $table->string('model', 120);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'source', 'created_at']);
        });

        // Evaluarea AI a unei candidaturi: doar recomandare, decizia rămâne la om.
        Schema::create('job_application_evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_application_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('verdict', 20);
            $table->unsignedTinyInteger('score');
            $table->text('reason');
            $table->json('checks')->nullable();
            $table->string('source', 10);
            $table->string('model', 120);
            $table->string('criteria_hash', 64)->nullable();
            $table->timestamp('evaluated_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_application_evaluations');
        Schema::dropIfExists('ai_usages');
        Schema::dropIfExists('ai_settings');
    }
};
