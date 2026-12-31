{{-- CV-ul primit la o candidatură, pentru companie (docs/PLAN.md §14A). $cv e deja filtrat după confidențialitate. --}}
<x-layouts::app :title="$cv->name !== '' ? $cv->name : __('CV')">
    <div class="mx-auto flex w-full max-w-5xl flex-col gap-6" data-test="application-cv-page">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <flux:heading size="xl" level="1">{{ $cv->name !== '' ? $cv->name : $application->user->name }}</flux:heading>
                <flux:subheading>{{ __('Applied :date', ['date' => $application->created_at->isoFormat('ll')]) }} · {{ $application->job->text('title', app()->getLocale()) }}</flux:subheading>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if (count($resume->locales()) > 1)
                    <div class="flex items-center rounded-lg border border-zinc-200 p-0.5 dark:border-zinc-700" role="group" aria-label="{{ __('CV language') }}">
                        @foreach ($resume->locales() as $code)
                            <a href="{{ route('company.applications.cv', ['application' => $application, 'lang' => $code]) }}" lang="{{ $code }}" title="{{ \App\Enums\Locale::from($code)->nativeName() }}"
                                @if ($code === $cv->locale) aria-current="page" @endif
                                @class(['rounded-md px-2.5 py-1 text-xs font-semibold uppercase', 'bg-zinc-900 text-white dark:bg-white dark:text-zinc-900' => $code === $cv->locale, 'text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-700' => $code !== $cv->locale])>{{ $code }}</a>
                        @endforeach
                    </div>
                @endif
                <flux:button size="sm" variant="ghost" icon="arrow-left" :href="route('company.jobs.applications', $application->job_post_id)" wire:navigate>{{ __('Applications') }}</flux:button>
                <flux:button size="sm" variant="primary" icon="arrow-down-tray" :href="route('company.applications.pdf', ['application' => $application, 'lang' => $cv->locale])" data-test="application-cv-pdf">{{ __('Download PDF') }}</flux:button>
            </div>
        </div>

        <article class="overflow-hidden rounded-xl bg-white text-zinc-900 shadow-sm ring-1 ring-zinc-200 dark:ring-zinc-700" data-test="application-cv">
            {!! $html !!}
        </article>
    </div>
</x-layouts::app>
