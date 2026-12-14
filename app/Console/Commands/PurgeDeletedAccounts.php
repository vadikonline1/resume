<?php

namespace App\Console\Commands;

use App\Models\Resume;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Șterge definitiv conturile dezactivate mai demult de ACCOUNT_PURGE_AFTER_DAYS zile (docs/PLAN.md §12).
 *
 * Ștergerea cascadează în baza de date (CV-uri, trimiteri, statistici, importuri). Fotografiile sunt
 * fișiere pe disc, deci CV-urile se șterg explicit, ca să se apeleze și curățarea din modelul Resume.
 */
class PurgeDeletedAccounts extends Command
{
    protected $signature = 'accounts:purge {--days= : Zile de la dezactivare (implicit ACCOUNT_PURGE_AFTER_DAYS)}';

    protected $description = 'Șterge definitiv conturile și datele lor după perioada de grație';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?? config('gdpr.account_purge_after_days'));
        $cutoff = now()->subDays(max(0, $days));

        $purged = 0;

        User::onlyTrashed()
            ->where('deleted_at', '<=', $cutoff)
            ->chunkById(100, function ($users) use (&$purged): void {
                foreach ($users as $user) {
                    Resume::withTrashed()->where('user_id', $user->id)->get()->each->forceDelete();

                    $user->forceDelete();
                    $purged++;
                }
            });

        $this->components->info("Conturi șterse definitiv: {$purged}.");

        return self::SUCCESS;
    }
}
