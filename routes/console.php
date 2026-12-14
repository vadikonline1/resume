<?php

use App\Models\NotificationLog;
use App\Models\ResumeImport;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Importurile de CV expirate (draft mai vechi de 24h) se șterg cu tot cu fișier (GDPR, docs/PLAN.md §10A).
Schedule::command('model:prune', ['--model' => [ResumeImport::class]])->hourly();

// Jurnalul notificărilor expediate: intrările mai vechi decât NOTIFICATION_LOG_RETENTION_DAYS (implicit 90).
Schedule::command('model:prune', ['--model' => [NotificationLog::class]])->daily();
