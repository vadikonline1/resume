<?php

namespace App\Listeners;

use App\Models\NotificationLog;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Throwable;

/**
 * Salvează fiecare email trimis (mailable sau notificare pe canalul mail) cu tot conținutul.
 */
class RecordSentMail
{
    public function handle(MessageSent $event): void
    {
        if (! config('notifications.log_enabled', true)) {
            return;
        }

        try {
            $message = $event->message;
            $data = $event->data;

            NotificationLog::create([
                'channel' => 'mail',
                'type' => $data['__laravel_notification'] ?? $data['__laravel_mailable'] ?? null,
                'notification_id' => $data['__laravel_notification_id'] ?? null,
                'from' => $this->addresses($message->getFrom()),
                'to' => $this->addresses($message->getTo()),
                'cc' => $this->addresses($message->getCc()),
                'bcc' => $this->addresses($message->getBcc()),
                'reply_to' => $this->addresses($message->getReplyTo()),
                'subject' => $message->getSubject(),
                'message_id' => $event->sent->getMessageId(),
                'html_body' => $this->body($message->getHtmlBody()),
                'text_body' => $this->body($message->getTextBody()),
                'headers' => $message->getHeaders()->toString(),
                'attachments' => $this->attachments($message),
                'sent_at' => now(),
            ]);
        } catch (Throwable $e) {
            // Jurnalul nu trebuie să blocheze trimiterea emailurilor.
            Log::warning('Nu am putut salva emailul în jurnalul de notificări: '.$e->getMessage());
        }
    }

    /**
     * @param  array<int, Address>  $addresses
     */
    private function addresses(array $addresses): ?string
    {
        if ($addresses === []) {
            return null;
        }

        return implode(', ', array_map(fn (Address $address) => $address->toString(), $addresses));
    }

    /**
     * @param  resource|string|null  $body
     */
    private function body(mixed $body): ?string
    {
        if (is_resource($body)) {
            rewind($body);

            return (string) stream_get_contents($body);
        }

        return $body === null ? null : (string) $body;
    }

    /**
     * @return list<array{name: string, content_type: string, size: int}>
     */
    private function attachments(Email $message): array
    {
        $list = [];

        foreach ($message->getAttachments() as $part) {
            $list[] = [
                'name' => (string) ($part->getFilename() ?? $part->getName() ?? 'attachment'),
                'content_type' => $part->getMediaType().'/'.$part->getMediaSubtype(),
                'size' => strlen($part->getBody()),
            ];
        }

        return $list;
    }
}
