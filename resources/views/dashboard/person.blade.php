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
