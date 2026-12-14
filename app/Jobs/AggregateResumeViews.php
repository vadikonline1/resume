<?php

namespace App\Jobs;

use App\Stats\ViewAggregator;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Job programat zilnic (routes/console.php): agregă vizualizările de până ieri în resume_view_daily,
 * apoi șterge rândurile brute mai vechi decât perioada de retenție. Ordinea contează: întâi agregarea.
 */
class AggregateResumeViews implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 600;

    public int $uniqueFor = 3600;

    public function handle(ViewAggregator $aggregator): void
    {
        $aggregator->aggregate();
        $aggregator->prune();
    }
}
