<?php

namespace App\Listeners;

use App\Models\NotificationLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Notificările pe alte canale decât mail (database, broadcast, ...).
 * Emailurile sunt salvate de RecordSentMail, cu tot conținutul; aici doar le legăm de destinatar.
 */
class RecordSentNotification
{
    public function handle(NotificationSent $event): void
    {
        if (! config('notifications.log_enabled', true)) {
            return;
        }

        try {
            if ($event->channel === 'mail') {
                // Emailul e deja salvat de RecordSentMail: îl legăm doar de destinatar.
                if ($event->notifiable instanceof Model && $event->notification->id) {
                    NotificationLog::where('channel', 'mail')
                        ->where('notification_id', $event->notification->id)
                        ->whereNull('notifiable_id')
                        ->update([
                            'notifiable_type' => $event->notifiable->getMorphClass(),
                            'notifiable_id' => $event->notifiable->getKey(),
                        ]);
                }

                return;
            }

            $notification = $event->notification;
            $notifiable = $event->notifiable;
            $payload = null;

            foreach (['to'.ucfirst($event->channel), 'toArray'] as $method) {
                if (method_exists($notification, $method)) {
                    $payload = $notification->{$method}($notifiable);
                    break;
                }
            }

            NotificationLog::create([
                'channel' => $event->channel,
                'type' => $notification::class,
                'notification_id' => $notification->id,
                'notifiable_type' => $notifiable instanceof Model ? $notifiable->getMorphClass() : null,
                'notifiable_id' => $notifiable instanceof Model ? $notifiable->getKey() : null,
                'to' => $notifiable instanceof Model ? (string) ($notifiable->getAttribute('email') ?? $notifiable->getKey()) : null,
                'subject' => class_basename($notification),
                'payload' => json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: null,
                'sent_at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::warning('Nu am putut salva notificarea în jurnal: '.$e->getMessage());
        }
    }
}
