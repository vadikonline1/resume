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
            <div class="flex flex-wrap items-center gap-x-2 text-zinc-600 dark:text-zinc-400">
                <span class="font-medium">{{ $job->company->name }}</span>
                <x-role-badge :role="\App\Enums\UserRole::Company" data-test="company-badge" />
                @if ($job->company->isVerified())
                    <flux:badge size="sm" color="green" icon="check-badge">{{ __('Verified') }}</flux:badge>
                @endif
            </div>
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

        @if (session('status') === 'job-applied')
            <flux:callout variant="success" icon="check-circle" data-test="job-applied-flash">
                <flux:callout.text>{{ __('Your application was sent.') }}
                    <flux:link :href="route('applications.index')" data-test="job-follow-application">{{ __('Follow it in My applications') }}</flux:link></flux:callout.text>
            </flux:callout>
        @elseif (session('status') === 'job-already-applied')
            <flux:callout icon="information-circle" data-test="job-already-applied-flash">
                <flux:callout.text>{{ __('You have already applied to this posting.') }}</flux:callout.text>
            </flux:callout>
        @endif

        <section class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-800" aria-labelledby="apply-with-cv" data-test="job-cv-apply">
            <h2 id="apply-with-cv" class="text-lg font-semibold">{{ __('Apply with your CV') }}</h2>

            @auth
                @if (auth()->user()->isPerson())
                    @if ($application && ! $application->isWithdrawn())
                        <div class="mt-3 flex flex-wrap items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300" data-test="job-application-sent">
                            {{ __('You applied on :date with the CV “:cv”.', ['date' => $application->created_at->isoFormat('ll'), 'cv' => $application->resume?->title ?? '—']) }}
                            <flux:badge size="sm" :color="$application->status->color()">{{ $application->status->label() }}</flux:badge>
                        </div>
                        <flux:button size="sm" class="mt-3" icon="clipboard-document-list" :href="route('applications.index')">{{ __('My applications') }}</flux:button>
                    @elseif ($resumes->isEmpty())
                        <p class="mt-3 text-sm text-zinc-600 dark:text-zinc-400">
                            {{ __('Create a CV first, then come back to apply.') }}
                            <a href="{{ route('resumes.index') }}" class="underline">{{ __('My CVs') }}</a>
                        </p>
                    @else
                        <form method="POST" action="{{ route('jobs.apply', ['job' => $job->id]) }}" class="mt-4 flex flex-col gap-4" data-test="job-apply-form">
                            @csrf
                            <flux:select name="resume_id" :label="__('CV to send')" required data-test="job-apply-resume">
                                @foreach ($resumes as $resume)
                                    <flux:select.option :value="$resume->id">{{ $resume->title }}</flux:select.option>
                                @endforeach
                            </flux:select>
                            <flux:textarea name="message" :label="__('Message (optional)')" rows="4" maxlength="2000" data-test="job-apply-message" />
                            <flux:text size="sm" data-test="job-apply-consent">{{ __('By applying you send this CV to :company, even if it is private on the web. The company sees your full name, email and phone. You can withdraw the application at any time.', ['company' => $job->company->name]) }}</flux:text>
                            <div>
                                <flux:button type="submit" variant="primary" icon="paper-airplane" data-test="job-apply-submit">{{ __('Apply') }}</flux:button>
                            </div>
                        </form>
                    @endif
                @else
                    <p class="mt-3 text-sm text-zinc-600 dark:text-zinc-400">{{ __('Only candidate accounts can apply with a CV.') }}</p>
                @endif
            @else
                <p class="mt-3 flex flex-wrap items-center gap-3 text-sm text-zinc-600 dark:text-zinc-400">
                    {{ __('Log in as a candidate to apply with your CV.') }}
                    <flux:button size="sm" :href="route('login')" data-test="job-apply-login">{{ __('Log in') }}</flux:button>
                </p>
            @endauth
        </section>

        @if ($job->apply_url || $job->apply_email)
            <section class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-800" aria-labelledby="how-to-apply">
                <h2 id="how-to-apply" class="text-lg font-semibold">{{ __('Other ways to apply') }}</h2>
                <div class="mt-3 flex flex-wrap items-center gap-3">
                    @if ($job->apply_url)
                        <flux:button icon="arrow-top-right-on-square" :href="$job->apply_url" target="_blank" rel="nofollow noopener noreferrer" data-test="job-apply-link">{{ __('Apply on the company website') }}</flux:button>
                    @endif
                    @if ($job->apply_email)
                        <flux:button icon="envelope" :href="'mailto:'.$job->apply_email" data-test="job-apply-email">{{ __('Apply by email') }}</flux:button>
                    @endif
                </div>
            </section>
        @endif
    </article>
@endsection
