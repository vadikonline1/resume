<?php

namespace App\Notifications;

use App\Enums\ApplicationStatus;
use App\Models\JobApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\App;

/**
 * Pentru candidat: compania a schimbat statusul candidaturii.
 */
class JobApplicationStatusChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public JobApplication $application, public ApplicationStatus $status)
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
        $job = $this->application->job()->withTrashed()->with('company')->firstOrFail();
        $title = $job->text('title', App::getLocale());
        $subject = __('Update on your application for “:job”', ['job' => $title]);

        return (new MailMessage)
            ->subject($subject)
            ->view(['html' => 'mail.platform-update', 'text' => 'mail.platform-update-text'], [
                'subject' => $subject,
                'intro' => __(':company set the status of your application for “:job” to: :status.', [
                    'company' => $job->company->name,
                    'job' => $title,
                    'status' => $this->status->label(),
                ]),
                'quote' => null,
                'actionLabel' => __('See my applications'),
                'actionUrl' => route('applications.index'),
                'note' => null,
            ]);
    }
}
