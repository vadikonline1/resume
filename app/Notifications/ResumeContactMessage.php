<?php

namespace App\Notifications;

use App\Models\Resume;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Mesajul unui vizitator către autorul CV-ului, trimis prin formularul „Contactează”.
 * Vizitatorul nu vede emailul persoanei; persoana îi răspunde direct (Reply-To = emailul vizitatorului).
 * Textul vizitatorului se afișează escapat, fără Markdown, ca să nu poată injecta linkuri sau HTML.
 */
class ResumeContactMessage extends Notification
{
    public function __construct(
        public Resume $resume,
        public string $senderName,
        public string $senderEmail,
        public string $body,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subject = __('New message about your CV “:title”', ['title' => $this->resume->title]);

        return (new MailMessage)
            ->subject($subject)
            ->replyTo($this->senderEmail, $this->senderName)
            ->view(['html' => 'mail.resume-contact', 'text' => 'mail.resume-contact-text'], [
                'subject' => $subject,
                'resume' => $this->resume,
                'senderName' => $this->senderName,
                'senderEmail' => $this->senderEmail,
                'body' => $this->body,
                'editUrl' => route('resumes.privacy', $this->resume),
            ]);
    }
}
