<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resumes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('slug', 80)->unique();
            $table->string('template_key', 40)->default('europass');
            $table->string('default_locale', 5)->default('ro');
            $table->json('enabled_locales');
            $table->boolean('is_published')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->json('privacy');
            $table->string('photo_path')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'deleted_at']);
        });

        Schema::create('resume_personal', function (Blueprint $table) {
            $table->id();
            $table->foreignId('resume_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('first_name', 100)->nullable();
            $table->string('last_name', 100)->nullable();
            $table->json('headline')->nullable();
            // Datele sensibile sunt criptate (cast „encrypted”), deci coloane text.
            $table->text('email')->nullable();
            $table->text('phone')->nullable();
            $table->text('address')->nullable();
            $table->text('birth_date')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('country', 100)->nullable();
            $table->string('nationality', 100)->nullable();
            $table->json('links')->nullable();
            $table->timestamps();
        });

        Schema::create('resume_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('resume_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->json('title')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_visible')->default(true);
            $table->timestamps();

            $table->index(['resume_id', 'position']);
        });

        Schema::create('resume_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('section_id')->constrained('resume_sections')->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->json('title')->nullable();
            $table->json('subtitle')->nullable();
            $table->json('location')->nullable();
            $table->json('description')->nullable();
            $table->json('meta')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->boolean('is_current')->default(false);
            $table->timestamps();

            $table->index(['section_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resume_items');
        Schema::dropIfExists('resume_sections');
        Schema::dropIfExists('resume_personal');
        Schema::dropIfExists('resumes');
    }
};
