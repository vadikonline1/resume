<?php

namespace App\Jobs;

use App\Services\TelegramPublisher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Publică un anunț sau un CV public în grupul Telegram. Eșecurile temporare (rețea, limită de cereri,
 * erori 5xx) se reîncearcă; cele definitive se marchează în telegram_posts (vezi telegram:topics).
 */
class PublishToTelegram implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    /** @var list<int> Pauzele dintre reîncercări, în secunde. */
    public array $backoff = [60, 300, 900, 1800];

    public function __construct(public string $type, public int $id)
    {
        // Obiectul trebuie să fie salvat în baza de date înainte de publicare.
        $this->afterCommit();
    }

    public function handle(TelegramPublisher $publisher): void
    {
        // Două evenimente apropiate (ex. publicare și republicare) nu trimit două mesaje.
        Cache::lock('telegram-publish:'.$this->type.':'.$this->id, 120)
            ->block(30, fn () => $publisher->publish($this->type, $this->id));
    }

    public function failed(Throwable $exception): void
    {
        app(TelegramPublisher::class)->markFailed($this->type, $this->id, $exception->getMessage());
    }
}
