<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('telegram_id', 32)->nullable();
            $table->timestamp('two_factor_email_enabled_at')->nullable();
            $table->timestamp('two_factor_telegram_enabled_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['telegram_id', 'two_factor_email_enabled_at', 'two_factor_telegram_enabled_at']);
        });
    }
};
