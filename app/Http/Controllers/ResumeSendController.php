<?php

namespace App\Http\Controllers;

use App\Applications\ApplicationTimeline;
use App\Enums\ApplicationStatus;
use App\Models\EmailSuppression;
use App\Models\ResumeSend;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * Linkurile din emailurile de trimitere (docs/PLAN.md §8):
 * - /t/{token}: redirecționează la CV cu utm_* și token-ul, ca vizita să fie legată de trimitere;
 * - dezabonarea destinatarului (semnată, cu confirmare prin POST, ca scanerele de email să nu dezaboneze singure);
 * - răspunsul companiei din email (acceptat, refuzat, în așteptare): tot semnat, cu confirmare prin POST.
 */
class ResumeSendController extends Controller
{
    public function track(string $token): RedirectResponse
    {
        $send = ResumeSend::query()->with('resume')->where('tracking_token', $token)->first();
        abort_if($send === null || $send->resume === null, 404);

        return redirect()
            ->route('resumes.public', [
                'locale' => $send->locale,
                'slug' => $send->resume->slug,
                'utm_source' => $send->utmSource(),
                'utm_medium' => 'email',
                'utm_campaign' => 'cv_send',
                'utm_content' => $send->tracking_token,
            ])
            ->header('Cache-Control', 'no-store');
    }

    public function unsubscribeForm(string $token): View
    {
        $send = $this->sendFor($token);

        return view('resumes.unsubscribe', [
            'email' => $send->recipient_email,
            'done' => false,
        ]);
    }

    public function unsubscribe(string $token): View
    {
        $send = $this->sendFor($token);

        EmailSuppression::query()->firstOrCreate(
            ['email' => $send->recipient_email],
            ['reason' => 'unsubscribed'],
        );

        // Trimiterile încă în coadă către această adresă nu mai pleacă.
        ResumeSend::query()
            ->where('recipient_email', $send->recipient_email)
            ->where('status', ResumeSend::STATUS_QUEUED)
            ->update(['status' => ResumeSend::STATUS_SUPPRESSED, 'error' => 'unsubscribed']);

        return view('resumes.unsubscribe', [
            'email' => $send->recipient_email,
            'done' => true,
        ]);
    }

    /**
     * Pagina de confirmare a răspunsului companiei (GET nu schimbă nimic).
     */
    public function respondForm(string $token, string $decision): View
    {
        $send = $this->respondableSendFor($token);

        return view('resumes.respond', [
            'email' => $send->recipient_email,
            'status' => $this->decisionFor($decision),
            'done' => false,
        ]);
    }

    public function respond(string $token, string $decision): View
    {
        $send = $this->respondableSendFor($token);
        $status = $this->decisionFor($decision);

        app(ApplicationTimeline::class)->emailResponded($send, $status);

        return view('resumes.respond', [
            'email' => $send->recipient_email,
            'status' => $status,
            'done' => true,
        ]);
    }

    private function decisionFor(string $decision): ApplicationStatus
    {
        $status = ApplicationStatus::tryFrom($decision);
        abort_if($status === null || ! in_array($status, ApplicationStatus::chosenByCompany(), true), 404);

        return $status;
    }

    /** Răspunsul are sens doar pentru un email care a plecat efectiv. */
    private function respondableSendFor(string $token): ResumeSend
    {
        $send = $this->sendFor($token);
        abort_unless($send->status === ResumeSend::STATUS_SENT, 404);

        return $send;
    }

    private function sendFor(string $token): ResumeSend
    {
        $send = ResumeSend::query()->where('tracking_token', $token)->first();
        abort_if($send === null, 404);

        return $send;
    }
}
