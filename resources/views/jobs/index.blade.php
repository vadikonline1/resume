@extends('jobs.layout')

@php
    $currentLocale = app()->getLocale();
    $pageTitle = __('Job postings');
    $remoteOptions = \App\Enums\JobRemote::cases();
    $typeOptions = \App\Enums\EmploymentType::cases();
    $hasFilters = collect($filters)->filter(fn ($value) => filled($value))->isNotEmpty();
@endphp

@section('head')
    <link rel="canonical" href="{{ route('jobs.index', ['locale' => $currentLocale]) }}" />
    @foreach (\App\Enums\Locale::cases() as $alternate)
        <link rel="alternate" hreflang="{{ $alternate->value }}" href="{{ route('jobs.index', ['locale' => $alternate->value]) }}" />
    @endforeach
@endsection

@section('content')
    <div class="flex flex-col gap-6">
        <div>
            <flux:heading size="xl" level="1">{{ __('Job postings') }}</flux:heading>
            <flux:subheading>{{ __('Open positions from companies on the platform. Search by keywords or filter by category, location and work mode.') }}</flux:subheading>
        </div>

        <form method="GET" action="{{ route('jobs.index', ['locale' => $currentLocale]) }}" class="grid gap-4 rounded-xl border border-zinc-200 bg-white p-4 sm:grid-cols-2 lg:grid-cols-3 lg:items-end dark:border-zinc-700 dark:bg-zinc-800" data-test="jobs-filters">
            <flux:input type="search" name="q" maxlength="100" icon="magnifying-glass" :value="$filters['q'] ?? ''" :label="__('Keywords')" :placeholder="__('Job title, skill or company')" data-test="jobs-filter-q" />
            <flux:select name="category" :label="__('Category')" data-test="jobs-filter-category">
                <flux:select.option value="">{{ __('Any category') }}</flux:select.option>
                @foreach (\App\Enums\PostCategory::cases() as $option)
                    <flux:select.option :value="$option->value" :selected="($filters['category'] ?? '') === $option->value">{{ $option->label() }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input name="location" :value="$filters['location'] ?? ''" :label="__('Location')" :placeholder="__('Any location')" data-test="jobs-filter-location" />
            <flux:select name="remote" :label="__('Work mode')" data-test="jobs-filter-remote">
                <flux:select.option value="">{{ __('Any work mode') }}</flux:select.option>
                @foreach ($remoteOptions as $option)
                    <flux:select.option :value="$option->value" :selected="($filters['remote'] ?? '') === $option->value">{{ $option->label() }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select name="employment_type" :label="__('Employment type')" data-test="jobs-filter-type">
                <flux:select.option value="">{{ __('Any type') }}</flux:select.option>
                @foreach ($typeOptions as $option)
                    <flux:select.option :value="$option->value" :selected="($filters['employment_type'] ?? '') === $option->value">{{ $option->label() }}</flux:select.option>
                @endforeach
            </flux:select>
            <div class="flex gap-2">
                <flux:button type="submit" variant="primary" data-test="jobs-filter-submit">{{ __('Filter') }}</flux:button>
                @if ($hasFilters)
                    <flux:button :href="route('jobs.index', ['locale' => $currentLocale])" variant="ghost" data-test="jobs-filter-reset">{{ __('Reset') }}</flux:button>
                @endif
            </div>
        </form>

        @if ($jobs->isEmpty())
            <div class="rounded-xl border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-600" data-test="jobs-public-empty">
                <flux:heading>{{ __('No job postings match your filters') }}</flux:heading>
                <flux:text>{{ __('Try other filters, or check again later.') }}</flux:text>
            </div>
        @else
            <ul class="flex flex-col gap-3" data-test="jobs-public-list">
                @foreach ($jobs as $job)
                    <li wire:key="public-job-{{ $job->id }}" class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-800" data-test="jobs-public-item">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                            <div class="min-w-0">
                                <h2 class="text-lg font-semibold">
                                    <a href="{{ route('jobs.show', ['locale' => $currentLocale, 'job' => $job->id]) }}" class="hover:underline">{{ $job->text('title', $currentLocale) }}</a>
                                </h2>
                                <div class="mt-1 flex flex-wrap items-center gap-x-2 text-sm text-zinc-600 dark:text-zinc-400">
                                    <span>{{ $job->company->name }}</span>
                                    @if ($job->company->isVerified())
                                        <flux:badge size="sm" color="green" icon="check-badge">{{ __('Verified') }}</flux:badge>
                                    @endif
                                </div>
                            </div>
                            <p class="whitespace-nowrap text-xs text-zinc-500">{{ __('Published :date', ['date' => $job->published_at?->diffForHumans()]) }}</p>
                        </div>
                        <div class="mt-3 flex flex-wrap gap-2 text-sm">
                            @if ($job->location)
                                <flux:badge size="sm" icon="map-pin">{{ $job->location }}</flux:badge>
                            @endif
                            <flux:badge size="sm">{{ $job->remote->label() }}</flux:badge>
                            @if ($job->category)
                                <flux:badge size="sm">{{ $job->category->label() }}</flux:badge>
                            @endif
                            @if ($job->employment_type)
                                <flux:badge size="sm">{{ $job->employment_type->label() }}</flux:badge>
                            @endif
                            @if ($job->salaryLabel())
                                <flux:badge size="sm" color="zinc" icon="banknotes">{{ $job->salaryLabel() }}</flux:badge>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>

            <div>{{ $jobs->links() }}</div>
        @endif
    </div>
@endsection
