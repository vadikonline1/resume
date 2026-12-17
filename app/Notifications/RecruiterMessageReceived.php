<?php

namespace App\Notifications;

use App\Models\RecruiterMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Notificare pentru recrutor: a sosit un mesaj nou în inbox. Textul expeditorului e afișat escapat, fără Markdown.
 */
class RecruiterMessageReceived extends Notification
{
    public function __construct(public RecruiterMessage $message) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subject = __('New message in your recruiter inbox');

        return (new MailMessage)
            ->subject($subject)
            ->replyTo($this->message->sender_email, $this->message->sender_name)
            ->view(['html' => 'mail.recruiter-message', 'text' => 'mail.recruiter-message-text'], [
                'subject' => $subject,
                'senderName' => $this->message->sender_name,
                'senderEmail' => $this->message->sender_email,
                'body' => $this->message->body,
                'inboxUrl' => route('recruiter.messages'),
            ]);
    }
}
