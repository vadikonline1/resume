<?php

namespace App\Mail;

use App\Enums\ApplicationStatus;
use App\Models\ResumeSend;
use App\Resumes\ResumeRenderer;
use App\Resumes\ResumeViewModel;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

/**
 * Emailul cu CV-ul către o companie (docs/PLAN.md §8). Linkul din email trece prin /t/{token}, ca deschiderea
 * să fie atribuită trimiterii. Reply-To = emailul persoanei; PDF-ul conține doar datele vizibile vizitatorilor.
 */
class ResumeSendMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public ResumeSend $send)
    {
        // Textul emailului e în limba CV-ului, nu a persoanei care trimite.
        $this->locale($send->locale);
    }

    public function envelope(): Envelope
    {
        $owner = $this->send->user;

        return new Envelope(
            subject: $this->send->subject,
            replyTo: [new Address($owner->email, $owner->name)],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.resume-send',
            text: 'mail.resume-send-text',
            with: [
                'name' => $this->cv()->name,
                // Nu „$message”: Laravel pune deja $message (Illuminate\Mail\Message) în view-urile de email.
                'body' => $this->send->message,
                'openUrl' => route('resumes.send.track', ['token' => $this->send->tracking_token]),
                'responses' => $this->responseLinks(),
                'unsubscribeUrl' => $this->unsubscribeUrl(),
                'attached' => $this->send->attach_pdf,
            ],
        );
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        if (! $this->send->attach_pdf) {
            return [];
        }

        $renderer = app(ResumeRenderer::class);
        $cv = $this->cv();
        $pdf = $renderer->pdf($cv);

        return [Attachment::fromData(fn () => $pdf, $renderer->fileName($cv))->withMime('application/pdf')];
    }

    public function headers(): Headers
    {
        return new Headers(text: ['List-Unsubscribe' => '<'.$this->unsubscribeUrl().'>']);
    }

    /**
     * Datele CV-ului așa cum le văd vizitatorii (câmpurile ascunse lipsesc și din email, și din PDF).
     */
    private function cv(): ResumeViewModel
    {
        $resume = $this->send->resume;

        return app(ResumeRenderer::class)->viewModel($resume, $this->send->locale, privacy: $resume->privacySettings());
    }

    /**
     * Butoanele pentru companie: acceptă, lasă în așteptare, refuză. Linkurile sunt semnate și duc la o pagină de confirmare.
     *
     * @return list<array{label: string, url: string, color: string}>
     */
    private function responseLinks(): array
    {
        $colors = [
            ApplicationStatus::Accepted->value => '#16a34a',
            ApplicationStatus::Pending->value => '#52525b',
            ApplicationStatus::Rejected->value => '#dc2626',
        ];

        return collect(ApplicationStatus::chosenByCompany())
            ->map(fn (ApplicationStatus $status) => [
                'label' => $status->actionLabel(),
                'url' => URL::signedRoute('resumes.send.respond', ['token' => $this->send->tracking_token, 'decision' => $status->value]),
                'color' => $colors[$status->value],
            ])
            ->values()
            ->all();
    }

    private function unsubscribeUrl(): string
    {
        return URL::signedRoute('resumes.send.unsubscribe', ['token' => $this->send->tracking_token]);
    }
}
