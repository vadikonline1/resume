<?php

namespace App\Jobs;

use App\Applications\ApplicationTimeline;
use App\Mail\ResumeSendMail;
use App\Models\EmailSuppression;
use App\Models\ResumeSend;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Trimite un destinatar al unei trimiteri de CV (docs/PLAN.md §8). Verifică din nou dezabonarea și
 * vizibilitatea CV-ului, fiindcă între timp pot să se fi schimbat.
 */
class SendResumeEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(public int $sendId) {}

    public function handle(): void
    {
        $send = ResumeSend::query()->with('resume.user')->find($this->sendId);

        if ($send === null || $send->status !== ResumeSend::STATUS_QUEUED) {
            return;
        }

        if ($send->resume === null || $send->resume->mode() === 'private') {
            $send->update(['status' => ResumeSend::STATUS_FAILED, 'error' => 'cv_not_public']);

            return;
        }

        if (EmailSuppression::covers($send->recipient_email)) {
            $send->update(['status' => ResumeSend::STATUS_SUPPRESSED, 'error' => 'unsubscribed']);

            return;
        }

        Mail::to($send->recipient_email)->send(new ResumeSendMail($send));

        $send->update(['status' => ResumeSend::STATUS_SENT, 'sent_at' => now(), 'error' => null]);

        app(ApplicationTimeline::class)->sent($send);
    }

    public function failed(?Throwable $exception): void
    {
        report($exception);
        Log::warning('Trimiterea CV-ului pe email a eșuat.', ['send_id' => $this->sendId]);

        ResumeSend::query()->whereKey($this->sendId)->update(['status' => ResumeSend::STATUS_FAILED, 'error' => 'send_failed']);
    }
}
