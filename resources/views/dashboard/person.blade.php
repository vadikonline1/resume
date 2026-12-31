@php($resumeCount = auth()->user()->resumes()->count())
<div class="grid gap-4 md:grid-cols-3" data-test="dashboard-person">
    <div class="flex flex-col gap-2 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
        <flux:icon name="document-text" class="size-6 text-zinc-500" />
        <flux:heading>{{ __('My CVs') }}</flux:heading>
        <flux:text>{{ __('Build your Europass-style CV with sections, templates and live preview.') }}</flux:text>
        <div class="mt-auto flex items-center gap-3">
            <flux:button size="sm" variant="primary" :href="route('resumes.index')" wire:navigate data-test="dashboard-resumes">
                {{ $resumeCount ? __('Open my CVs') : __('Create a CV') }}
            </flux:button>
            @if ($resumeCount)
                <flux:text size="sm">{{ trans_choice(':count CV|:count CVs', $resumeCount) }}</flux:text>
            @endif
        </div>
    </div>
    <div class="flex flex-col gap-2 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
        <flux:icon name="language" class="size-6 text-zinc-500" />
        <flux:heading>{{ __('Translations') }}</flux:heading>
        <flux:text>{{ __('Translate your CV into Romanian, Russian and English.') }}</flux:text>
        @if ($resumeCount)
            <flux:button size="sm" class="mt-auto self-start" :href="route('resumes.index')" wire:navigate>{{ __('Open my CVs') }}</flux:button>
        @endif
    </div>
    @php($stats = (new \App\Stats\ResumeStats(auth()->user()->resumes()->pluck('id')->all()))->totals(30))
    <div class="flex flex-col gap-2 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700" data-test="dashboard-stats">
        <flux:icon name="chart-bar" class="size-6 text-zinc-500" />
        <flux:heading>{{ __('Statistics') }}</flux:heading>
        <div class="flex items-baseline gap-4">
            <div><span class="text-2xl font-semibold tabular-nums text-zinc-900 dark:text-white" data-test="dashboard-stats-views">{{ number_format($stats['views']) }}</span> <flux:text size="sm" class="inline">{{ __('views') }}</flux:text></div>
            <div><span class="text-2xl font-semibold tabular-nums text-zinc-900 dark:text-white">{{ number_format($stats['visitors']) }}</span> <flux:text size="sm" class="inline">{{ __('visitors') }}</flux:text></div>
        </div>
        <flux:text size="sm">{{ __('last :days days', ['days' => 30]) }}</flux:text>
        <flux:button size="sm" class="mt-auto self-start" :href="route('stats')" wire:navigate data-test="dashboard-stats-link">{{ __('View statistics') }}</flux:button>
    </div>
</div>

<div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
    <flux:heading>{{ __('Get started') }}</flux:heading>
    <ul class="mt-3 flex flex-col gap-2 text-sm">
        <li class="flex items-center gap-2">
            <flux:icon.check-circle variant="mini" class="text-emerald-500" />
            {{ __('Account created') }}
        </li>
        <li class="flex items-center gap-2">
            <flux:icon.check-circle variant="mini" class="text-emerald-500" />
            {{ __('Email address verified') }}
        </li>
        <li class="flex items-center gap-2">
            @if ($resumeCount)
                <flux:icon.check-circle variant="mini" class="text-emerald-500" />
                {{ __('First CV created') }}
            @else
                <flux:icon.document-plus variant="mini" class="text-zinc-400" />
                <flux:link :href="route('resumes.index')" wire:navigate>{{ __('Create your first CV') }}</flux:link>
            @endif
        </li>
        <li class="flex items-center gap-2">
            <flux:icon.language variant="mini" class="text-zinc-400" />
            <span>{{ __('Interface language') }}: <flux:link :href="route('profile.edit')" wire:navigate>{{ \App\Enums\Locale::from(app()->getLocale())->nativeName() }}</flux:link></span>
        </li>
    </ul>
</div>

@php($applications = \App\Models\JobApplication::query()->where('user_id', auth()->id())->with(['job' => fn ($query) => $query->withTrashed()->with('company'), 'resume:id,title', 'events'])->latest('id')->limit(5)->get())
<div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700" data-test="dashboard-applications">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <flux:heading>{{ __('Jobs you applied to') }}</flux:heading>
        @if ($applications->isEmpty())
            <flux:button size="sm" icon="magnifying-glass" :href="route('jobs.index', app()->getLocale())" data-test="dashboard-find-jobs">{{ __('Find jobs') }}</flux:button>
        @else
            <flux:button size="sm" variant="ghost" icon-trailing="arrow-right" :href="route('applications.index')" wire:navigate data-test="dashboard-all-applications">{{ __('My applications') }}</flux:button>
        @endif
    </div>
    @if ($applications->isEmpty())
        <flux:text class="mt-2" data-test="dashboard-applications-empty">{{ __('You have not applied to any job posting yet.') }}</flux:text>
    @else
        <ul class="mt-3 divide-y divide-zinc-200 text-sm dark:divide-zinc-700" data-test="dashboard-applications-list">
            @foreach ($applications as $application)
                <li class="flex flex-wrap items-center justify-between gap-2 py-3" wire:key="application-{{ $application->id }}" data-test="dashboard-application">
                    <div class="min-w-0">
                        @if ($application->job->isListed() && ! $application->job->trashed())
                            <a href="{{ route('jobs.show', ['locale' => app()->getLocale(), 'job' => $application->job_post_id]) }}" class="font-medium hover:underline">{{ $application->job->text('title', app()->getLocale()) }}</a>
                        @else
                            <span class="font-medium">{{ $application->job->text('title', app()->getLocale()) }}</span>
                        @endif
                        <div class="text-zinc-600 dark:text-zinc-400">{{ $application->job->company->name }}@if ($application->resume) · {{ $application->resume->title }}@endif</div>
                    </div>
                    <div class="flex flex-col items-end gap-1">
                        <flux:badge size="sm" :color="$application->status->color()" data-test="dashboard-application-status">{{ $application->status->label() }}</flux:badge>
                        <span class="whitespace-nowrap text-xs text-zinc-500">{{ __('Applied :date', ['date' => $application->created_at->isoFormat('ll')]) }}</span>
                    </div>
                    <details class="w-full text-sm" data-test="dashboard-application-timeline">
                        <summary class="cursor-pointer text-zinc-600 dark:text-zinc-400">{{ __('Application timeline') }}</summary>
                        <div class="mt-2">@include('partials.application-timeline', ['events' => $application->events])</div>
                    </details>
                </li>
            @endforeach
        </ul>
    @endif
</div>
