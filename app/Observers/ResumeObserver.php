<?php

namespace App\Observers;

use App\Models\Resume;
use App\Services\TelegramPublisher;

/**
 * Un CV devenit public (sau schimbat cât timp e public) se trimite în Telegram, o singură dată.
 */
class ResumeObserver
{
    public function __construct(private TelegramPublisher $telegram) {}

    public function saved(Resume $resume): void
    {
        if ($resume->mode() === 'public' && ($resume->wasRecentlyCreated || $resume->wasChanged(['privacy', 'category']))) {
            $this->telegram->schedule($resume);
        }
    }
}
