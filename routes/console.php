<?php

use App\Jobs\AggregateResumeViews;
use App\Models\ApiRequestLog;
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

// Botul Telegram răspunde la /start cu ID-ul persoanei (fără webhook; merge și pe HTTP).
Schedule::command('telegram:poll')->everyMinute()->withoutOverlapping()
    ->when(fn () => filled(config('services.telegram.bot_token')));
// Jurnalul notificărilor expediate: intrările mai vechi decât NOTIFICATION_LOG_RETENTION_DAYS (implicit 90).
Schedule::command('model:prune', ['--model' => [NotificationLog::class]])->daily();

// Statistici CV (docs/PLAN.md §9): agregare zilnică în resume_view_daily, apoi ștergerea datelor brute
// mai vechi de 13 luni (CV_STATS_RAW_RETENTION_DAYS). Rulează prin coadă (database), merge și pe shared hosting.
Schedule::job(new AggregateResumeViews)->dailyAt('00:20')->name('aggregate-resume-views');

// Conturile șterse (docs/PLAN.md §12): după perioada de grație, datele se șterg definitiv.
Schedule::command('accounts:purge')->dailyAt('03:10');

// Anunțurile companiilor (docs/PLAN.md §10): după termen, anunțul publicat se închide automat.
Schedule::command('jobs:expire')->hourly();

// Cronologia aplicărilor (docs/PLAN.md §8): trimiterile fără răspuns după trei luni trec pe „fără răspuns”.
Schedule::command('applications:expire-no-response')->dailyAt('03:30');

// Jurnalul cererilor API (docs/PLAN.md §4): intrările mai vechi decât API_LOG_RETENTION_DAYS (implicit 30).
Schedule::command('model:prune', ['--model' => [ApiRequestLog::class]])->daily();

// Shared hosting (docs/PLAN.md §11.3): fără worker permanent, scheduler-ul golește coada din cron.
// Activ doar cu QUEUE_RUN_VIA_SCHEDULER=true; în Docker worker-ul rulează ca serviciu separat.
if (config('queue.run_via_scheduler')) {
    Schedule::command('queue:work --stop-when-empty --max-time=50')
        ->everyMinute()
        ->withoutOverlapping(2)
        ->name('queue-worker-via-scheduler');
}
