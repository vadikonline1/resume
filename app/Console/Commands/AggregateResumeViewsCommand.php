<?php

namespace App\Console\Commands;

use App\Stats\ViewAggregator;
use Illuminate\Console\Command;

class AggregateResumeViewsCommand extends Command
{
    protected $signature = 'resume-views:aggregate
        {--no-prune : Nu șterge rândurile brute vechi}';

    protected $description = 'Agregă vizualizările CV-urilor pe zile (resume_view_daily) și șterge datele brute mai vechi decât retenția';

    public function handle(ViewAggregator $aggregator): int
    {
        $rows = $aggregator->aggregate();
        $this->components->info("Agregat: {$rows} rânduri zilnice.");

        if (! $this->option('no-prune')) {
            $deleted = $aggregator->prune();
            $this->components->info("Șterse: {$deleted} vizualizări brute mai vechi de {$aggregator->retentionCutoff()->toDateString()}.");
        }

        return self::SUCCESS;
    }
}
