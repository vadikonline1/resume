<?php

namespace App\Applications;

use App\Enums\ApplicationStatus;
use App\Models\ApplicationEvent;
use App\Models\JobApplication;
use App\Models\Resume;
use App\Models\ResumeSend;
use App\Notifications\JobApplicationStatusChanged;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;

/**
 * Scrie pașii cronologiei unei aplicări (docs/PLAN.md §8, §10). Fiecare metodă e apelată în momentul în care
 * pasul chiar s-a întâmplat, ca să rămână în jurnal chiar dacă ulterior se schimbă statusul.
 */
class ApplicationTimeline
{
    /** CV-ul trimis pe email a plecat efectiv (după coadă). */
    public function sent(ResumeSend $send): void
    {
        $this->log(ApplicationEvent::TYPE_SENT, [
            'user_id' => $send->user_id,
            'resume_send_id' => $send->id,
            'actor' => $send->recipient_domain,
        ], $send->sent_at ?? now());
    }

    /**
     * Deschiderea CV-ului de către companie: din linkul emailului (send_id) sau din linkul candidaturii (utm_content).
     * Apelat doar când ViewRecorder a înregistrat vizita (fără boți, fără dublură de 30 de minute).
     */
    public function opened(Resume $resume, Request $request, ?int $sendId): void
    {
        if ($sendId !== null) {
            $send = ResumeSend::query()->find($sendId);
            if ($send !== null) {
                $this->log(ApplicationEvent::TYPE_OPENED, [
                    'user_id' => $send->user_id,
                    'resume_send_id' => $send->id,
                    'actor' => $send->recipient_domain,
                ]);
            }

            return;
        }

        $applicationId = JobApplication::idForToken($resume, $request->query('utm_content'));
        if ($applicationId === null) {
            return;
        }

        // Anunțul poate fi șters (soft delete): cronologia păstrează numele firmei.
        $application = JobApplication::query()
            ->with(['job' => fn ($query) => $query->withTrashed()->with('company')])
            ->find($applicationId);
        if ($application === null) {
            return;
        }

        $this->log(ApplicationEvent::TYPE_OPENED, [
            'user_id' => $application->user_id,
            'job_application_id' => $application->id,
            'actor' => $application->job->company->name,
        ]);
    }

    /** Compania a răspuns din emailul de trimitere (acceptat, refuzat sau în așteptare). */
    public function emailResponded(ResumeSend $send, ApplicationStatus $status): void
    {
        $send->forceFill(['response' => $status, 'responded_at' => now()])->save();

        $this->log(ApplicationEvent::TYPE_RESPONSE, [
            'user_id' => $send->user_id,
            'resume_send_id' => $send->id,
            'status' => $status,
            'actor' => $send->recipient_domain,
        ]);
    }

    /** Trei luni fără răspuns (sau în așteptare): statusul trece automat pe „fără răspuns”. */
    public function emailExpired(ResumeSend $send, CarbonInterface $at): void
    {
        $send->forceFill(['response' => ApplicationStatus::NoResponse, 'responded_at' => $at])->save();

        $this->log(ApplicationEvent::TYPE_NO_RESPONSE, [
            'user_id' => $send->user_id,
            'resume_send_id' => $send->id,
            'status' => ApplicationStatus::NoResponse,
            'actor' => $send->recipient_domain,
        ], $at);
    }

    /** Compania a schimbat statusul unei candidaturi de pe platformă. */
    public function platformStatusChanged(JobApplication $application, ApplicationStatus $status, ?string $actor): void
    {
        // Același status ales din nou nu e un pas nou și nu mai anunță candidatul.
        if ($application->status === $status) {
            return;
        }

        $application->forceFill(['status' => $status, 'status_changed_at' => now()])->save();

        $this->log(ApplicationEvent::TYPE_RESPONSE, [
            'user_id' => $application->user_id,
            'job_application_id' => $application->id,
            'status' => $status,
            'actor' => $actor,
        ]);

        $application->user?->notify((new JobApplicationStatusChanged($application, $status))->locale($application->user->preferredLanguage()));
    }

    /** Candidatul și-a retras candidatura: compania nu mai vede candidatura și nici CV-ul. */
    public function withdrawn(JobApplication $application): void
    {
        $application->forceFill(['status' => ApplicationStatus::Withdrawn, 'status_changed_at' => now()])->save();
        $application->evaluation()->delete();

        $this->log(ApplicationEvent::TYPE_WITHDRAWN, [
            'user_id' => $application->user_id,
            'job_application_id' => $application->id,
        ]);
    }

    /** Candidatul aplică din nou după retragere: candidatura reîncepe, cu istoricul păstrat. */
    public function reapplied(JobApplication $application, int $resumeId, ?string $message): void
    {
        $application->forceFill([
            'resume_id' => $resumeId,
            'message' => $message,
            'status' => ApplicationStatus::Pending,
            'status_changed_at' => null,
            'seen_at' => null,
        ])->save();

        $this->log(ApplicationEvent::TYPE_APPLIED, [
            'user_id' => $application->user_id,
            'job_application_id' => $application->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function log(string $type, array $attributes, ?CarbonInterface $at = null): void
    {
        ApplicationEvent::query()->create($attributes + [
            'type' => $type,
            'occurred_at' => $at ?? now(),
        ]);
    }
}
