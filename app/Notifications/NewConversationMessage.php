<?php

namespace App\Notifications;

use App\Models\ConversationMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Mesaj nou într-o conversație companie–candidat. Răspunsul se scrie pe platformă, ca adresele să rămână ascunse.
 */
class NewConversationMessage extends Notification implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public ConversationMessage $message)
    {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $conversation = $this->message->conversation;
        $from = $this->message->from_company
            ? $conversation->company->name
            : ($this->message->sender->name ?? __('Candidate'));
        $subject = __('New message from :name', ['name' => $from]);

        return (new MailMessage)
            ->subject($subject)
            ->view(['html' => 'mail.platform-update', 'text' => 'mail.platform-update-text'], [
                'subject' => $subject,
                'intro' => $this->message->from_company
                    ? __(':name wrote to you about your CV.', ['name' => $from])
                    : __(':name replied to your company.', ['name' => $from]),
                'quote' => $this->message->body,
                'actionLabel' => __('Read and reply'),
                'actionUrl' => route('messages.show', $conversation),
                'note' => __('Reply on the platform. Your email address was not shown.'),
            ]);
    }
}
