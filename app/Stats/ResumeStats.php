<?php

namespace App\Stats;

use App\Models\ResumeView;
use App\Models\ResumeViewDaily;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Statisticile pentru dashboard (docs/PLAN.md §9), pentru un set de CV-uri ale aceleiași persoane.
 *
 * Zilele deja agregate se citesc din resume_view_daily, restul (de obicei ieri și azi) din resume_views.
 * „Vizitatori unici” = suma vizitatorilor unici pe zi: hash-ul se schimbă zilnic, deci nu se pot lega zilele între ele.
 */
class ResumeStats
{
    private readonly ?CarbonImmutable $aggregatedThrough;

    /**
     * @param  list<int>  $resumeIds
     */
    public function __construct(
        private readonly array $resumeIds,
        private readonly ?string $locale = null,
    ) {
        $this->aggregatedThrough = ViewAggregator::aggregatedThrough();
    }

    /**
     * Vizualizări, PDF-uri și vizitatori pe fiecare zi din ultimele $days zile (inclusiv azi).
     *
     * @return array<string, array{views: int, pdf_views: int, visitors: int}>
     */
    public function daily(int $days): array
    {
        $today = CarbonImmutable::today();
        $from = $today->subDays($days - 1);

        $series = [];
        for ($day = $from; $day->lessThanOrEqualTo($today); $day = $day->addDay()) {
            $series[$day->toDateString()] = ['views' => 0, 'pdf_views' => 0, 'visitors' => 0];
        }

        if ($this->resumeIds === []) {
            return $series;
        }

        foreach ($this->dailyRows($from, $today) as $date => $row) {
            if (isset($series[$date])) {
                $series[$date] = $row;
            }
        }

        return $series;
    }

    /**
     * @return array{views: int, pdf_views: int, visitors: int}
     */
    public function totals(int $days): array
    {
        return array_reduce($this->daily($days), fn (array $carry, array $row) => [
            'views' => $carry['views'] + $row['views'],
            'pdf_views' => $carry['pdf_views'] + $row['pdf_views'],
            'visitors' => $carry['visitors'] + $row['visitors'],
        ], ['views' => 0, 'pdf_views' => 0, 'visitors' => 0]);
    }

    /**
     * Toate vizualizările paginii publice, de la început (agregat + brut).
     */
    public function allTimeViews(): int
    {
        if ($this->resumeIds === []) {
            return 0;
        }

        $aggregated = $this->aggregatedThrough
            ? (int) $this->dailyQuery()->where('day', '<=', $this->aggregatedThrough->toDateString())->sum('views')
            : 0;

        $raw = $this->rawQuery()
            ->where('kind', ResumeView::KIND_PAGE)
            ->when($this->aggregatedThrough, fn (Builder $q, CarbonImmutable $through) => $q->where('viewed_on', '>', $through->toDateString()))
            ->count();

        return $aggregated + $raw;
    }

    /**
     * Sursele (utm_source + medium + campaign) din ultimele $days zile, cele mai frecvente primele.
     *
     * @return Collection<int, array{source: string|null, medium: string|null, campaign: string|null, views: int, visitors: int}>
     */
    public function sources(int $days, int $limit = 10): Collection
    {
        return $this->grouped($days, ['utm_source', 'utm_medium', 'utm_campaign'], $limit)
            ->map(fn (array $row) => [
                'source' => $row['key'][0],
                'medium' => $row['key'][1],
                'campaign' => $row['key'][2],
                'views' => $row['views'],
                'visitors' => $row['visitors'],
            ]);
    }

    /**
     * @return Collection<int, array{host: string, views: int, visitors: int}>
     */
    public function referrers(int $days, int $limit = 10): Collection
    {
        return $this->grouped($days, ['referrer_host'], $limit, fn (Builder $q) => $q->whereNotNull('referrer_host'))
            ->map(fn (array $row) => ['host' => (string) $row['key'][0], 'views' => $row['views'], 'visitors' => $row['visitors']]);
    }

    /**
     * @return Collection<int, array{locale: string, views: int, visitors: int}>
     */
    public function locales(int $days): Collection
    {
        return $this->grouped($days, ['locale'], 10)
            ->map(fn (array $row) => ['locale' => (string) $row['key'][0], 'views' => $row['views'], 'visitors' => $row['visitors']]);
    }

    /**
     * Țările apar doar dacă e configurat CV_STATS_COUNTRY_HEADER.
     *
     * @return Collection<int, array{country: string, views: int, visitors: int}>
     */
    public function countries(int $days, int $limit = 10): Collection
    {
        return $this->grouped($days, ['country'], $limit, fn (Builder $q) => $q->whereNotNull('country'))
            ->map(fn (array $row) => ['country' => (string) $row['key'][0], 'views' => $row['views'], 'visitors' => $row['visitors']]);
    }

    /**
     * Vizualizările paginii publice per CV în ultimele $days zile (pentru filtrul pe CV și lista de CV-uri).
     *
     * @return array<int, int>
     */
    public function viewsPerResume(int $days): array
    {
        $result = array_fill_keys($this->resumeIds, 0);
        if ($this->resumeIds === []) {
            return $result;
        }

        $from = CarbonImmutable::today()->subDays($days - 1);
        [$dailyTo, $rawFrom] = $this->split($from);

        if ($dailyTo !== null) {
            $this->dailyQuery()
                ->whereBetween('day', [$from->toDateString(), $dailyTo->toDateString()])
                ->groupBy('resume_id')
                ->select('resume_id')
                ->selectRaw('SUM(views) AS views')
                ->toBase()->get()
                ->each(function (object $row) use (&$result) {
                    $result[(int) $row->resume_id] += (int) $row->views;
                });
        }

        $this->rawQuery()
            ->where('kind', ResumeView::KIND_PAGE)
            ->where('viewed_on', '>=', $rawFrom->toDateString())
            ->groupBy('resume_id')
            ->select('resume_id')
            ->selectRaw('COUNT(*) AS views')
            ->toBase()->get()
            ->each(function (object $row) use (&$result) {
                $result[(int) $row->resume_id] += (int) $row->views;
            });

        return $result;
    }

    /**
     * @return array<string, array{views: int, pdf_views: int, visitors: int}>
     */
    private function dailyRows(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = [];
        [$dailyTo, $rawFrom] = $this->split($from);

        if ($dailyTo !== null) {
            $this->dailyQuery()
                ->whereBetween('day', [$from->toDateString(), $dailyTo->toDateString()])
                ->groupBy('day')
                ->select('day')
                ->selectRaw('SUM(views) AS views, SUM(pdf_views) AS pdf_views, SUM(visitors) AS visitors')
                ->toBase()->get()
                ->each(function (object $row) use (&$rows) {
                    $rows[CarbonImmutable::parse((string) $row->day)->toDateString()] = [
                        'views' => (int) $row->views,
                        'pdf_views' => (int) $row->pdf_views,
                        'visitors' => (int) $row->visitors,
                    ];
                });
        }

        $this->rawQuery()
            ->whereBetween('viewed_on', [$rawFrom->toDateString(), $to->toDateString()])
            ->groupBy('viewed_on')
            ->select('viewed_on')
            ->selectRaw("SUM(CASE WHEN kind = 'page' THEN 1 ELSE 0 END) AS views")
            ->selectRaw("SUM(CASE WHEN kind = 'pdf' THEN 1 ELSE 0 END) AS pdf_views")
            ->selectRaw('COUNT(DISTINCT visitor_hash) AS visitors')
            ->toBase()->get()
            ->each(function (object $row) use (&$rows) {
                $rows[CarbonImmutable::parse((string) $row->viewed_on)->toDateString()] = [
                    'views' => (int) $row->views,
                    'pdf_views' => (int) $row->pdf_views,
                    'visitors' => (int) $row->visitors,
                ];
            });

        return $rows;
    }

    /**
     * Împarte intervalul: zilele până la ultima zi agregată vin din agregat, restul din rândurile brute.
     *
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable}
     */
    private function split(CarbonImmutable $from): array
    {
        if ($this->aggregatedThrough === null || $this->aggregatedThrough->lessThan($from)) {
            return [null, $from];
        }

        return [$this->aggregatedThrough, $this->aggregatedThrough->addDay()];
    }

    /**
     * Grupări pe dimensiuni din rândurile brute (sursele și referrerii nu sunt în agregat).
     * Se numără doar deschiderile paginii; vizitatorii unici = perechi distincte (vizitator, zi).
     *
     * @param  list<string>  $columns
     * @param  (callable(Builder<ResumeView>): mixed)|null  $scope
     * @return Collection<int, array{key: list<string|null>, views: int, visitors: int}>
     */
    private function grouped(int $days, array $columns, int $limit, ?callable $scope = null): Collection
    {
        if ($this->resumeIds === []) {
            return collect();
        }

        $from = CarbonImmutable::today()->subDays($days - 1);

        $totals = [];
        $this->rawQuery()
            ->where('kind', ResumeView::KIND_PAGE)
            ->where('viewed_on', '>=', $from->toDateString())
            ->when($scope, fn (Builder $q) => $scope($q))
            ->groupBy([...$columns, 'viewed_on'])
            ->select([...$columns, 'viewed_on'])
            ->selectRaw('COUNT(*) AS views, COUNT(DISTINCT visitor_hash) AS visitors')
            ->toBase()
            ->get()
            // Al doilea pas în PHP: suma pe zile (vizitatorii unici sunt pe zi).
            ->each(function (object $row) use ($columns, &$totals): void {
                $data = (array) $row;
                $key = array_map(fn (string $column) => isset($data[$column]) ? (string) $data[$column] : null, $columns);
                $id = json_encode($key, JSON_THROW_ON_ERROR);

                $totals[$id] ??= ['key' => $key, 'views' => 0, 'visitors' => 0];
                $totals[$id]['views'] += (int) $data['views'];
                $totals[$id]['visitors'] += (int) $data['visitors'];
            });

        return collect(array_values($totals))
            ->sortByDesc('views')
            ->take($limit)
            ->values();
    }

    /**
     * @return Builder<ResumeView>
     */
    private function rawQuery(): Builder
    {
        return ResumeView::query()
            ->whereIn('resume_id', $this->resumeIds)
            ->when($this->locale, fn (Builder $q, string $locale) => $q->where('locale', $locale));
    }

    /**
     * @return Builder<ResumeViewDaily>
     */
    private function dailyQuery(): Builder
    {
        return ResumeViewDaily::query()
            ->whereIn('resume_id', $this->resumeIds)
            ->when($this->locale, fn (Builder $q, string $locale) => $q->where('locale', $locale));
    }
}
