<?php

use App\Models\ResumeImport;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Importurile de CV expirate (draft mai vechi de 24h) se șterg cu tot cu fișier (GDPR, docs/PLAN.md §10A).
Schedule::command('model:prune', ['--model' => [ResumeImport::class]])->hourly();

// Botul Telegram răspunde la /start cu ID-ul persoanei (fără webhook; merge și pe HTTP).
Schedule::command('telegram:poll')->everyMinute()->withoutOverlapping()
    ->when(fn () => filled(config('services.telegram.bot_token')));
