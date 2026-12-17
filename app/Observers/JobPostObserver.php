<?php

namespace App\Observers;

use App\Enums\JobStatus;
use App\Models\JobPost;
use App\Services\TelegramPublisher;

/**
 * Publicarea unui anunț (din panou, din API sau din moderare) îl trimite în Telegram.
 */
class JobPostObserver
{
    public function __construct(private TelegramPublisher $telegram) {}

    public function saved(JobPost $job): void
    {
        if ($job->status === JobStatus::Published && ($job->wasRecentlyCreated || $job->wasChanged('status'))) {
            $this->telegram->schedule($job);
        }
    }
}
