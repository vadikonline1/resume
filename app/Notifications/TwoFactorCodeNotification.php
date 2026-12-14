<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TwoFactorCodeNotification extends Notification
{
    public function __construct(public string $code, public int $minutes) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Your verification code: :code', ['code' => $this->code]))
            ->line(__('Use this code to confirm your identity on :app:', ['app' => config('app.name')]))
            ->line('**'.$this->code.'**')
            ->line(__('The code expires in :minutes minutes.', ['minutes' => $this->minutes]))
            ->line(__('If you did not try to log in, change your password.'));
    }
}
