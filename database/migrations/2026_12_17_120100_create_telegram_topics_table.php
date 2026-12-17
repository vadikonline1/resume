<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // category NULL = topicul implicit (anunțurile și CV-urile fără mapare de categorie).
        Schema::create('telegram_topics', function (Blueprint $table) {
            $table->id();
            $table->string('category', 30)->nullable()->unique();
            $table->unsignedBigInteger('thread_id');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_topics');
    }
};
