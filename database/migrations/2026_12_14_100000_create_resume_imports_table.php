<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resume_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('resume_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 20);
            $table->string('status', 20)->default('uploaded');
            // Fișierul încărcat stă pe discul privat doar până la procesare.
            $table->string('file_path')->nullable();
            $table->string('original_name')->nullable();
            $table->boolean('use_ai')->default(false);
            $table->string('extractor', 20)->nullable();
            $table->string('detected_locale', 5)->nullable();
            // Textul extras și draftul conțin date personale: criptate (cast „encrypted”), deci coloane text.
            $table->longText('extracted_text')->nullable();
            $table->longText('draft')->nullable();
            $table->json('warnings')->nullable();
            $table->string('error')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resume_imports');
    }
};
