@extends('jobs.layout')

@php
    $currentLocale = app()->getLocale();
    $title = $job->text('title', $currentLocale);
    $pageTitle = $title;
    $metaDescription = \Illuminate\Support\Str::limit(\App\Support\RichText::plain($job->text('description', $currentLocale)), 160);
    $jsonLd = array_filter([
        '@context' => 'https://schema.org',
        '@type' => 'JobPosting',
        'title' => $title,
        'description' => $job->text('description', $currentLocale),
        'datePosted' => $job->published_at?->toDateString(),
        'validThrough' => $job->expires_at?->toIso8601String(),
        'employmentType' => $job->employment_type?->schemaOrg(),
        'jobLocationType' => $job->remote === \App\Enums\JobRemote::Remote ? 'TELECOMMUTE' : null,
        'jobLocation' => $job->location ? ['@type' => 'Place', 'address' => array_filter(['@type' => 'PostalAddress', 'addressLocality' => $job->location, 'addressCountry' => $job->company->country])] : null,
        'hiringOrganization' => array_filter(['@type' => 'Organization', 'name' => $job->company->name, 'sameAs' => $job->company->website]),
    ]);
@endphp

@section('head')
    <link rel="canonical" href="{{ route('jobs.show', ['locale' => $currentLocale, 'job' => $job->id]) }}" />
    @foreach (\App\Enums\Locale::cases() as $alternate)
        <link rel="alternate" hreflang="{{ $alternate->value }}" href="{{ route('jobs.show', ['locale' => $alternate->value, 'job' => $job->id]) }}" />
    @endforeach
    <script type="application/ld+json">{!! json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endsection

@section('content')
    <article class="flex flex-col gap-6" data-test="job-public">
        <a href="{{ route('jobs.index', ['locale' => $currentLocale]) }}" class="text-sm text-zinc-600 hover:underline dark:text-zinc-400">← {{ __('All job postings') }}</a>

        <header class="flex flex-col gap-3">
            <h1 class="text-3xl font-semibold tracking-tight" data-test="job-public-title">{{ $title }}</h1>
            <p class="flex flex-wrap items-center gap-x-2 text-zinc-600 dark:text-zinc-400">
                <span class="font-medium">{{ $job->company->name }}</span>
                @if ($job->company->isVerified())
                    <flux:badge size="sm" color="green" icon="check-badge">{{ __('Verified') }}</flux:badge>
                @endif
            </p>
            <div class="flex flex-wrap gap-2 text-sm">
                @if ($job->location)
                    <flux:badge icon="map-pin">{{ $job->location }}</flux:badge>
                @endif
                <flux:badge>{{ $job->remote->label() }}</flux:badge>
                @if ($job->employment_type)
                    <flux:badge>{{ $job->employment_type->label() }}</flux:badge>
                @endif
                @if ($job->salaryLabel())
                    <flux:badge color="zinc" icon="banknotes" data-test="job-public-salary">{{ $job->salaryLabel() }}</flux:badge>
                @endif
            </div>
            <p class="text-sm text-zinc-500">
                {{ __('Published :date', ['date' => $job->published_at?->isoFormat('ll')]) }}
                · {{ __('Visible until :date', ['date' => $job->expires_at?->isoFormat('ll')]) }}
            </p>
        </header>

        @if ($job->getTranslation('description', $currentLocale, false) === '')
            <flux:callout icon="language" data-test="job-public-fallback">
                <flux:callout.text>{{ __('This posting is not translated into your language yet. The text is shown in the language the company wrote it in.') }}</flux:callout.text>
            </flux:callout>
        @endif

        <div class="rich-text-view leading-relaxed text-zinc-800 dark:text-zinc-200" data-test="job-public-description">{!! \App\Support\RichText::toHtml($job->text('description', $currentLocale)) !!}</div>

        <section class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-800" aria-labelledby="how-to-apply">
            <h2 id="how-to-apply" class="text-lg font-semibold">{{ __('How to apply') }}</h2>
            <div class="mt-3 flex flex-wrap items-center gap-3">
                @if ($job->apply_url)
                    <flux:button variant="primary" icon="arrow-top-right-on-square" :href="$job->apply_url" target="_blank" rel="nofollow noopener noreferrer" data-test="job-apply-link">{{ __('Apply on the company website') }}</flux:button>
                @endif
                @if ($job->apply_email)
                    <flux:button :variant="$job->apply_url ? 'ghost' : 'primary'" icon="envelope" :href="'mailto:'.$job->apply_email" data-test="job-apply-email">{{ __('Apply by email') }}</flux:button>
                @endif
                @unless ($job->apply_url || $job->apply_email)
                    <flux:text>{{ __('The company did not add a way to apply.') }}</flux:text>
                @endunless
            </div>
        </section>
    </article>
@endsection
