<?php

namespace App\Notifications;

use App\Models\Company;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CompanyInvitationNotification extends Notification
{
    public function __construct(
        public Company $company,
        public User $inviter,
        public string $token,
        public CarbonInterface $expiresAt,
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
        return (new MailMessage)
            ->subject(__('Invitation to join :company', ['company' => $this->company->name]))
            ->line(__(':name invited you to join the company :company on :app.', [
                'name' => $this->inviter->name,
                'company' => $this->company->name,
                'app' => config('app.name'),
            ]))
            ->action(__('View invitation'), route('invitations.show', $this->token))
            ->line(__('The invitation expires on :date.', ['date' => $this->expiresAt->isoFormat('LL')]))
            ->line(__('If you were not expecting this invitation, you can ignore this email.'));
    }
}
