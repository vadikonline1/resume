<?php

namespace App\Stats;

use App\Models\ResumeView;
use App\Models\ResumeViewDaily;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Agregarea zilnică a vizualizărilor și ștergerea datelor brute vechi (docs/PLAN.md §9 și §12).
 *
 * Agregarea e idempotentă: recalculează zilele de la ultima zi agregată (inclusiv) până ieri, din rândurile brute.
 * Se rescriu doar zilele care mai au rânduri brute, deci agregatul zilelor mai vechi decât retenția nu se pierde.
 */
class ViewAggregator
{
    /**
     * @return int numărul de rânduri zilnice scrise
     */
    public function aggregate(?CarbonImmutable $until = null): int
    {
        $to = ($until ?? CarbonImmutable::yesterday())->startOfDay();
        $from = $this->firstDayToAggregate();

        if ($from === null || $from->greaterThan($to)) {
            return 0;
        }

        $rows = ResumeView::query()
            ->whereBetween('viewed_on', [$from->toDateString(), $to->toDateString()])
            ->groupBy('resume_id', 'viewed_on', 'locale')
            ->select('resume_id', 'viewed_on', 'locale')
            ->selectRaw("SUM(CASE WHEN kind = 'page' THEN 1 ELSE 0 END) AS page_views")
            ->selectRaw("SUM(CASE WHEN kind = 'pdf' THEN 1 ELSE 0 END) AS pdf_views")
            ->selectRaw('COUNT(DISTINCT visitor_hash) AS visitors')
            ->toBase()
            ->get()
            ->map(fn (object $row) => [
                'resume_id' => (int) $row->resume_id,
                'day' => CarbonImmutable::parse((string) $row->viewed_on)->toDateString(),
                'locale' => (string) $row->locale,
                'views' => (int) $row->page_views,
                'pdf_views' => (int) $row->pdf_views,
                'visitors' => (int) $row->visitors,
            ]);

        // Se rescriu doar zilele care au rânduri brute: agregatul zilelor deja șterse (retenție) rămâne neatins.
        $days = $rows->pluck('day')->unique()->values();

        DB::transaction(function () use ($days, $rows): void {
            foreach ($days->chunk(200) as $chunk) {
                ResumeViewDaily::query()->whereIn('day', $chunk->all())->delete();
            }

            foreach ($rows->chunk(500) as $chunk) {
                ResumeViewDaily::query()->insert($chunk->values()->all());
            }
        });

        return $rows->count();
    }

    /**
     * Șterge rândurile brute mai vechi decât perioada de retenție (implicit 13 luni). Agregatul rămâne.
     */
    public function prune(): int
    {
        return ResumeView::query()->where('viewed_on', '<', $this->retentionCutoff()->toDateString())->delete();
    }

    /**
     * Ultima zi pentru care există agregat (zilele de după se citesc din rândurile brute).
     */
    public static function aggregatedThrough(): ?CarbonImmutable
    {
        $day = ResumeViewDaily::query()->max('day');

        return $day ? CarbonImmutable::parse((string) $day)->startOfDay() : null;
    }

    public function retentionCutoff(): CarbonImmutable
    {
        return CarbonImmutable::today()->subDays(max(1, (int) config('resumes.stats.raw_retention_days')));
    }

    private function firstDayToAggregate(): ?CarbonImmutable
    {
        $last = self::aggregatedThrough();

        if ($last !== null) {
            $from = $last;
        } else {
            $first = ResumeView::query()->min('viewed_on');
            if (! $first) {
                return null;
            }
            $from = CarbonImmutable::parse((string) $first)->startOfDay();
        }

        return $from;
    }
}
