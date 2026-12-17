<?php

namespace App\Console\Commands;

use App\Applications\ApplicationTimeline;
use App\Enums\ApplicationStatus;
use App\Models\ResumeSend;
use Illuminate\Console\Command;

/**
 * Trimiterile de CV pe email la care compania nu a răspuns (sau a lăsat „în așteptare”) după trei luni
 * primesc automat statusul „fără răspuns” (docs/PLAN.md §8). Data din cronologie e ziua în care expiră, nu ziua rulării.
 */
class ExpireApplicationResponses extends Command
{
    protected $signature = 'applications:expire-no-response';

    protected $description = 'Trece pe „fără răspuns” trimiterile de CV fără răspuns sau în așteptare după trei luni';

    public function handle(ApplicationTimeline $timeline): int
    {
        $months = max(1, (int) config('resumes.send.no_response_months'));
        $cutoff = now()->subMonths($months);
        $expired = 0;

        ResumeSend::query()
            ->where('status', ResumeSend::STATUS_SENT)
            ->where('sent_at', '<=', $cutoff)
            ->where(fn ($query) => $query
                ->whereNull('response')
                ->orWhere('response', ApplicationStatus::Pending->value))
            ->chunkById(200, function ($sends) use ($timeline, $months, &$expired) {
                foreach ($sends as $send) {
                    $timeline->emailExpired($send, ($send->sent_at?->copy() ?? now())->addMonths($months));
                    $expired++;
                }
            });

        $this->components->info("Trimiteri trecute pe „fără răspuns”: {$expired}.");

        return self::SUCCESS;
    }
}
