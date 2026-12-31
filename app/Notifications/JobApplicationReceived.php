<?php

namespace App\Notifications;

use App\Models\JobApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\App;

/**
 * Pentru companie: cineva a candidat la un anunț.
 */
class JobApplicationReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public JobApplication $application)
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
        $job = $this->application->job()->withTrashed()->firstOrFail();
        $title = $job->text('title', App::getLocale());
        $subject = __('New application for “:job”', ['job' => $title]);

        return (new MailMessage)
            ->subject($subject)
            ->view(['html' => 'mail.platform-update', 'text' => 'mail.platform-update-text'], [
                'subject' => $subject,
                'intro' => __(':name applied to “:job”.', ['name' => $this->application->user->name ?? __('Candidate'), 'job' => $title]),
                'quote' => $this->application->message,
                'actionLabel' => __('Open the application'),
                'actionUrl' => route('company.jobs.applications', $job),
                'note' => __('You can open the CV, write to the candidate and change the status from the applications page.'),
            ]);
    }
}
