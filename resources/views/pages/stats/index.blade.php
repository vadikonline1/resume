<?php

use App\Enums\Locale;
use App\Models\Resume;
use App\Stats\ResumeStats;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Statisticile CV-urilor persoanei (docs/PLAN.md §9): carduri, grafic pe zile (7/30/90), surse utm, referreri,
 * limbi și țări, cu filtru pe CV și pe limbă. Persoana vede doar CV-urile ei.
 */
new #[Title('Statistics')] class extends Component {
    public const RANGES = [7, 30, 90];

    #[Url(except: 30)]
    public int $range = 30;

    #[Url(as: 'cv', except: 0)]
    public int $resumeId = 0;

    #[Url(as: 'lang', except: '')]
    public string $locale = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Resume::class);
        $this->normalize();
    }

    public function updated(): void
    {
        $this->normalize();
        unset($this->stats, $this->summary);
    }

    /**
     * Valori din URL necunoscute sau străine (CV-ul altcuiva) revin la implicit, fără eroare.
     */
    private function normalize(): void
    {
        if (! in_array($this->range, self::RANGES, true)) {
            $this->range = 30;
        }

        if ($this->resumeId !== 0 && ! $this->resumes->contains('id', $this->resumeId)) {
            $this->resumeId = 0;
        }

        if ($this->locale !== '' && ! in_array($this->locale, Locale::values(), true)) {
            $this->locale = '';
        }
    }

    /**
     * @return Collection<int, Resume>
     */
    #[Computed]
    public function resumes(): Collection
    {
        return Auth::user()->resumes()->orderBy('title')->get(['id', 'title', 'slug', 'default_locale', 'privacy']);
    }

    #[Computed]
    public function stats(): ResumeStats
    {
        $ids = $this->resumeId !== 0 ? [$this->resumeId] : $this->resumes->pluck('id')->all();

        return new ResumeStats($ids, $this->locale ?: null);
    }

    /**
     * Toate cifrele afișate, calculate o singură dată pe randare.
     *
     * @return array<string, mixed>
     */
    #[Computed]
    public function summary(): array
    {
        $stats = $this->stats;
        $daily = $stats->daily(max($this->range, 30));
        $inRange = array_slice($daily, -$this->range, null, true);
        $sum = fn (array $days, string $key) => array_sum(array_column($days, $key));

        return [
            'daily' => $inRange,
            'views' => $sum($inRange, 'views'),
            'visitors' => $sum($inRange, 'visitors'),
            'pdf' => $sum($inRange, 'pdf_views'),
            'last7' => $sum(array_slice($daily, -7, null, true), 'views'),
            'last30' => $sum(array_slice($daily, -30, null, true), 'views'),
            'allTime' => $stats->allTimeViews(),
            'sources' => $stats->sources($this->range),
            'referrers' => $stats->referrers($this->range),
            'locales' => $stats->locales($this->range),
            'countries' => $stats->countries($this->range),
            'perResume' => $this->resumeId === 0 ? $stats->viewsPerResume($this->range) : [],
        ];
    }
}; ?>

@php($s = $this->summary)
@php($max = max(1, ...array_column($s['daily'], 'views')))
@php($dateFormat = fn (string $date, string $format) => CarbonImmutable::parse($date)->locale(app()->getLocale())->translatedFormat($format))

<div class="flex w-full flex-col gap-6" data-test="stats-page">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <flux:heading size="xl" level="1">{{ __('Statistics') }}</flux:heading>
            <flux:subheading>{{ __('Who opened your public CV and where they came from. Your own visits, bots and repeated refreshes are not counted.') }}</flux:subheading>
        </div>
    </div>

    @if ($this->resumes->isEmpty())
        <div class="flex flex-col items-center gap-2 rounded-xl border border-dashed border-zinc-300 p-8 text-center dark:border-zinc-600" data-test="stats-no-resumes">
            <flux:icon.chart-bar class="size-8 text-zinc-400" />
            <flux:heading>{{ __('No CVs yet') }}</flux:heading>
            <flux:text>{{ __('Create a CV and share its public link to see statistics here.') }}</flux:text>
            <flux:button size="sm" variant="primary" :href="route('resumes.index')" wire:navigate>{{ __('Create a CV') }}</flux:button>
        </div>
    @else
        {{-- Filtre: un singur rând deasupra graficelor. --}}
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3" data-test="stats-filters">
            <flux:select wire:model.live="resumeId" :label="__('CV')" data-test="stats-filter-resume">
                <flux:select.option value="0">{{ __('All CVs') }}</flux:select.option>
                @foreach ($this->resumes as $resume)
                    <flux:select.option value="{{ $resume->id }}">{{ $resume->title }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live="locale" :label="__('CV language')" data-test="stats-filter-locale">
                <flux:select.option value="">{{ __('All languages') }}</flux:select.option>
                @foreach (Locale::cases() as $case)
                    <flux:select.option value="{{ $case->value }}">{{ $case->nativeName() }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:field>
                <flux:label>{{ __('Period') }}</flux:label>
                <flux:radio.group wire:model.live="range" variant="segmented" data-test="stats-filter-range">
                    @foreach ([7, 30, 90] as $days)
                        <flux:radio :value="$days" :label="__(':days days', ['days' => $days])" data-test="stats-range-{{ $days }}" />
                    @endforeach
                </flux:radio.group>
            </flux:field>
        </div>

        {{-- Carduri --}}
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4" data-test="stats-cards">
            @foreach ([
                ['key' => 'views', 'label' => __('Views'), 'value' => $s['views'], 'hint' => __('last :days days', ['days' => $this->range])],
                ['key' => 'visitors', 'label' => __('Unique visitors'), 'value' => $s['visitors'], 'hint' => __('counted per day')],
                ['key' => 'pdf', 'label' => __('PDF downloads'), 'value' => $s['pdf'], 'hint' => __('last :days days', ['days' => $this->range])],
                ['key' => 'all', 'label' => __('All-time views'), 'value' => $s['allTime'], 'hint' => __('7 days: :a · 30 days: :b', ['a' => number_format($s['last7']), 'b' => number_format($s['last30'])])],
            ] as $card)
                <div class="min-w-0 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" data-test="stats-card-{{ $card['key'] }}">
                    <flux:text size="sm">{{ $card['label'] }}</flux:text>
                    <div class="mt-1 text-2xl font-semibold tabular-nums text-zinc-900 dark:text-white" data-test="stats-value-{{ $card['key'] }}">{{ number_format($card['value']) }}</div>
                    <flux:text size="sm" class="mt-1 truncate">{{ $card['hint'] }}</flux:text>
                </div>
            @endforeach
        </div>

        {{-- Grafic pe zile: o singură serie (vizualizări), bare subțiri cu tooltip; tabelul de mai jos e varianta text. --}}
        <div class="min-w-0 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" data-test="stats-chart">
            <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                <flux:heading>{{ __('Views per day') }}</flux:heading>
                <flux:text size="sm">{{ __('max :count / day', ['count' => number_format($max)]) }}</flux:text>
            </div>
            @if ($s['views'] === 0 && $s['pdf'] === 0)
                <flux:text class="py-10 text-center" data-test="stats-chart-empty">{{ __('No views in this period yet. Share your CV link to get the first visitors.') }}</flux:text>
            @else
                <div class="relative flex h-44 items-end gap-[2px] border-b border-zinc-200 dark:border-zinc-700" role="img" aria-label="{{ __('Views per day') }}">
                    @foreach ($s['daily'] as $date => $row)
                        <div class="group relative flex h-full min-w-0 flex-1 items-end justify-center" wire:key="bar-{{ $date }}" data-test="stats-bar" data-date="{{ $date }}" data-views="{{ $row['views'] }}">
                            <div @class(['w-full max-w-10 rounded-t-[4px] bg-blue-600 transition-colors group-hover:bg-blue-700 dark:bg-blue-500 dark:group-hover:bg-blue-400', 'min-h-[2px]' => $row['views'] > 0]) style="height: {{ round($row['views'] / $max * 100, 2) }}%"></div>
                            <div class="pointer-events-none absolute bottom-full left-1/2 z-10 mb-1 hidden -translate-x-1/2 whitespace-nowrap rounded-md bg-zinc-900 px-2 py-1 text-xs text-white shadow group-hover:block dark:bg-zinc-100 dark:text-zinc-900">
                                <div class="font-medium">{{ $dateFormat($date, 'j M Y') }}</div>
                                <div>{{ __('Views') }}: {{ $row['views'] }} · {{ __('Visitors') }}: {{ $row['visitors'] }} · PDF: {{ $row['pdf_views'] }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-1 flex justify-between text-xs text-zinc-500 dark:text-zinc-400">
                    <span>{{ $dateFormat(array_key_first($s['daily']), 'j M') }}</span>
                    <span>{{ $dateFormat(array_key_last($s['daily']), 'j M') }}</span>
                </div>
                <details class="mt-3 text-sm">
                    <summary class="cursor-pointer text-zinc-600 dark:text-zinc-300">{{ __('Show as table') }}</summary>
                    <div class="mt-2 max-h-64 overflow-auto">
                        <table class="w-full text-left tabular-nums" data-test="stats-daily-table">
                            <thead class="text-zinc-500"><tr><th class="py-1 pr-2 font-medium">{{ __('Date') }}</th><th class="py-1 pr-2 text-right font-medium">{{ __('Views') }}</th><th class="py-1 pr-2 text-right font-medium">{{ __('Visitors') }}</th><th class="py-1 text-right font-medium">PDF</th></tr></thead>
                            <tbody>
                                @foreach (array_reverse($s['daily'], true) as $date => $row)
                                    <tr class="border-t border-zinc-100 dark:border-zinc-800"><td class="py-1 pr-2">{{ $dateFormat($date, 'j M Y') }}</td><td class="py-1 pr-2 text-right">{{ $row['views'] }}</td><td class="py-1 pr-2 text-right">{{ $row['visitors'] }}</td><td class="py-1 text-right">{{ $row['pdf_views'] }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </details>
            @endif
        </div>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            {{-- Surse utm --}}
            <div class="min-w-0 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" data-test="stats-sources">
                <flux:heading class="mb-2">{{ __('Sources (utm_source)') }}</flux:heading>
                @if ($s['sources']->isEmpty())
                    <flux:text size="sm">{{ __('No data for this period.') }}</flux:text>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm tabular-nums">
                            <thead class="text-zinc-500"><tr><th class="py-1 pr-2 font-medium">{{ __('Source') }}</th><th class="py-1 pr-2 font-medium">{{ __('Medium / campaign') }}</th><th class="py-1 pr-2 text-right font-medium">{{ __('Views') }}</th><th class="py-1 text-right font-medium">{{ __('Visitors') }}</th></tr></thead>
                            <tbody>
                                @foreach ($s['sources'] as $row)
                                    <tr class="border-t border-zinc-100 dark:border-zinc-800" data-test="stats-source-row">
                                        <td class="max-w-40 truncate py-1 pr-2 font-medium" title="{{ $row['source'] }}">{{ $row['source'] ?? __('(direct / no utm)') }}</td>
                                        <td class="max-w-40 truncate py-1 pr-2 text-zinc-500" title="{{ $row['medium'] }} {{ $row['campaign'] }}">{{ collect([$row['medium'], $row['campaign']])->filter()->implode(' / ') ?: '–' }}</td>
                                        <td class="py-1 pr-2 text-right">{{ $row['views'] }}</td>
                                        <td class="py-1 text-right">{{ $row['visitors'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            {{-- Referreri --}}
            <div class="min-w-0 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" data-test="stats-referrers">
                <flux:heading class="mb-2">{{ __('Referrers') }}</flux:heading>
                @if ($s['referrers']->isEmpty())
                    <flux:text size="sm">{{ __('No referring websites in this period.') }}</flux:text>
                @else
                    <table class="w-full text-left text-sm tabular-nums">
                        <thead class="text-zinc-500"><tr><th class="py-1 pr-2 font-medium">{{ __('Website') }}</th><th class="py-1 pr-2 text-right font-medium">{{ __('Views') }}</th><th class="py-1 text-right font-medium">{{ __('Visitors') }}</th></tr></thead>
                        <tbody>
                            @foreach ($s['referrers'] as $row)
                                <tr class="border-t border-zinc-100 dark:border-zinc-800" data-test="stats-referrer-row">
                                    <td class="max-w-56 truncate py-1 pr-2 font-medium" title="{{ $row['host'] }}">{{ $row['host'] }}</td>
                                    <td class="py-1 pr-2 text-right">{{ $row['views'] }}</td>
                                    <td class="py-1 text-right">{{ $row['visitors'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>

            {{-- Limbi --}}
            <div class="min-w-0 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" data-test="stats-locales">
                <flux:heading class="mb-2">{{ __('CV languages viewed') }}</flux:heading>
                @if ($s['locales']->isEmpty())
                    <flux:text size="sm">{{ __('No data for this period.') }}</flux:text>
                @else
                    <div class="flex flex-col gap-2">
                        @php($localeMax = max(1, $s['locales']->max('views')))
                        @foreach ($s['locales'] as $row)
                            <div class="flex items-center gap-3 text-sm" data-test="stats-locale-row">
                                <span class="w-20 shrink-0">{{ Locale::tryFrom($row['locale'])?->nativeName() ?? strtoupper($row['locale']) }}</span>
                                <div class="h-2 flex-1 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800"><div class="h-full rounded-full bg-blue-600 dark:bg-blue-500" style="width: {{ round($row['views'] / $localeMax * 100, 2) }}%"></div></div>
                                <span class="w-10 shrink-0 text-right tabular-nums">{{ $row['views'] }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Per CV (doar la „Toate CV-urile”) sau țări --}}
            @if ($this->resumeId === 0)
                <div class="min-w-0 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" data-test="stats-per-resume">
                    <flux:heading class="mb-2">{{ __('Views per CV') }}</flux:heading>
                    <table class="w-full text-left text-sm tabular-nums">
                        <tbody>
                            @foreach ($this->resumes->sortByDesc(fn ($r) => $s['perResume'][$r->id] ?? 0) as $resume)
                                <tr class="border-t border-zinc-100 first:border-t-0 dark:border-zinc-800" wire:key="per-resume-{{ $resume->id }}">
                                    <td class="max-w-56 truncate py-1 pr-2"><button type="button" class="truncate text-left font-medium hover:underline" wire:click="$set('resumeId', {{ $resume->id }})">{{ $resume->title }}</button></td>
                                    <td class="py-1 pr-2"><x-resume-mode-badge :mode="$resume->mode()" /></td>
                                    <td class="py-1 text-right" data-test="stats-per-resume-{{ $resume->id }}">{{ $s['perResume'][$resume->id] ?? 0 }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($s['countries']->isNotEmpty())
                <div class="min-w-0 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" data-test="stats-countries">
                    <flux:heading class="mb-2">{{ __('Countries') }}</flux:heading>
                    <table class="w-full text-left text-sm tabular-nums">
                        <tbody>
                            @foreach ($s['countries'] as $row)
                                <tr class="border-t border-zinc-100 first:border-t-0 dark:border-zinc-800">
                                    <td class="py-1 pr-2">{{ $row['country'] }}</td>
                                    <td class="py-1 text-right">{{ $row['views'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <flux:text size="sm" class="text-zinc-500">
            {{ __('Privacy: no cookies and no IP addresses are stored. Visitors are counted with an anonymous code that changes every day. Detailed data is kept for 13 months, then only daily totals remain.') }}
        </flux:text>
    @endif
</div>
