<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head', ['title' => __('Home')])
        <meta name="description" content="{{ __('Build your Europass-style CV, publish it on your own link, translate it into Romanian, Russian and English, and see who viewed it.') }}" />
        <link rel="canonical" href="{{ route('home.localized', app()->getLocale()) }}" />
        @foreach (\App\Enums\Locale::cases() as $alternate)
            <link rel="alternate" hreflang="{{ $alternate->value }}" href="{{ route('home.localized', $alternate->value) }}" />
        @endforeach
        <link rel="alternate" hreflang="x-default" href="{{ route('home') }}" />
    </head>
    <body class="min-h-screen bg-white text-zinc-800 antialiased dark:bg-zinc-900 dark:text-zinc-100">
        <header class="border-b border-zinc-200 bg-white/80 backdrop-blur dark:border-zinc-800 dark:bg-zinc-900/80">
            <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-6 py-4">
                <x-app-logo href="{{ route('home') }}" wire:navigate />

                <nav class="flex items-center gap-2" aria-label="{{ __('Main') }}">
                    <a href="#features" class="hidden px-3 py-2 text-sm text-zinc-600 hover:text-zinc-900 sm:inline dark:text-zinc-400 dark:hover:text-white">{{ __('Features') }}</a>
                    <a href="#how-it-works" class="hidden px-3 py-2 text-sm text-zinc-600 hover:text-zinc-900 sm:inline dark:text-zinc-400 dark:hover:text-white">{{ __('How it works') }}</a>
                    <a href="#jobs" class="hidden px-3 py-2 text-sm text-zinc-600 hover:text-zinc-900 md:inline dark:text-zinc-400 dark:hover:text-white">{{ __('Job postings') }}</a>
                    <a href="#companies" class="hidden px-3 py-2 text-sm text-zinc-600 hover:text-zinc-900 md:inline dark:text-zinc-400 dark:hover:text-white">{{ __('For companies') }}</a>

                    <x-locale-switcher />

                    @auth
                        <flux:button variant="primary" size="sm" :href="route('dashboard')" wire:navigate data-test="home-dashboard-link">
                            {{ __('Dashboard') }}
                        </flux:button>
                    @else
                        <flux:button variant="ghost" size="sm" :href="route('login')" wire:navigate data-test="home-login-link">
                            {{ __('Log in') }}
                        </flux:button>
                        @if (Route::has('register'))
                            <flux:button variant="primary" size="sm" :href="route('register')" wire:navigate data-test="home-register-link">
                                {{ __('Create account') }}
                            </flux:button>
                        @endif
                    @endauth
                </nav>
            </div>
        </header>

        <main>
            {{-- Hero --}}
            <section class="mx-auto grid max-w-6xl items-center gap-12 px-6 py-16 lg:grid-cols-2 lg:py-24">
                <div>
                    <p class="mb-4 inline-flex items-center gap-2 rounded-full border border-zinc-200 px-3 py-1 text-xs font-medium text-zinc-600 dark:border-zinc-700 dark:text-zinc-400">
                        <span class="size-1.5 rounded-full bg-emerald-500"></span>
                        {{ __('Open source · RO / RU / EN') }}
                    </p>
                    <h1 class="text-4xl font-semibold tracking-tight text-zinc-900 sm:text-5xl dark:text-white">
                        {{ __('Your CV, in Europass style, on your own link.') }}
                    </h1>
                    <p class="mt-6 max-w-xl text-lg text-zinc-600 dark:text-zinc-400">
                        {{ __('Build your CV once, translate it into Romanian, Russian and English, send it to companies by email and see who opened it and from where.') }}
                    </p>
                    <div class="mt-8 flex flex-wrap gap-3">
                        @auth
                            <flux:button variant="primary" :href="route('dashboard')" wire:navigate icon-trailing="arrow-right">
                                {{ __('Go to dashboard') }}
                            </flux:button>
                        @else
                            @if (Route::has('register'))
                                <flux:button variant="primary" :href="route('register')" wire:navigate icon-trailing="arrow-right">
                                    {{ __('Create your CV') }}
                                </flux:button>
                            @endif
                            <flux:button variant="outline" :href="route('login')" wire:navigate>
                                {{ __('I already have an account') }}
                            </flux:button>
                        @endauth
                    </div>
                </div>

                {{-- CV preview illustration --}}
                <div class="relative" aria-hidden="true">
                    <div class="absolute -inset-4 rounded-3xl bg-gradient-to-br from-sky-100 via-white to-emerald-100 blur-2xl dark:from-sky-950 dark:via-zinc-900 dark:to-emerald-950"></div>
                    <div class="relative rounded-2xl border border-zinc-200 bg-white p-6 shadow-xl dark:border-zinc-700 dark:bg-zinc-800">
                        <div class="flex items-center gap-4 border-b border-zinc-100 pb-5 dark:border-zinc-700">
                            <div class="flex size-14 items-center justify-center rounded-full bg-sky-600 text-lg font-semibold text-white">AP</div>
                            <div>
                                <div class="font-semibold text-zinc-900 dark:text-white">Ana Popescu</div>
                                <div class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('Frontend developer · Chișinău') }}</div>
                            </div>
                            <div class="ms-auto flex gap-1 text-xs font-medium">
                                <span class="rounded bg-zinc-900 px-2 py-0.5 text-white dark:bg-white dark:text-zinc-900">RO</span>
                                <span class="rounded bg-zinc-100 px-2 py-0.5 text-zinc-600 dark:bg-zinc-700 dark:text-zinc-300">RU</span>
                                <span class="rounded bg-zinc-100 px-2 py-0.5 text-zinc-600 dark:bg-zinc-700 dark:text-zinc-300">EN</span>
                            </div>
                        </div>
                        <div class="space-y-4 pt-5">
                            <div>
                                <div class="mb-2 text-xs font-semibold uppercase tracking-wide text-sky-700 dark:text-sky-400">{{ __('Work experience') }}</div>
                                <div class="h-2.5 w-3/4 rounded bg-zinc-200 dark:bg-zinc-700"></div>
                                <div class="mt-2 h-2 w-full rounded bg-zinc-100 dark:bg-zinc-700/60"></div>
                                <div class="mt-1.5 h-2 w-5/6 rounded bg-zinc-100 dark:bg-zinc-700/60"></div>
                            </div>
                            <div>
                                <div class="mb-2 text-xs font-semibold uppercase tracking-wide text-sky-700 dark:text-sky-400">{{ __('Education') }}</div>
                                <div class="h-2.5 w-2/3 rounded bg-zinc-200 dark:bg-zinc-700"></div>
                                <div class="mt-2 h-2 w-4/5 rounded bg-zinc-100 dark:bg-zinc-700/60"></div>
                            </div>
                        </div>
                        <div class="mt-6 grid grid-cols-3 gap-3 border-t border-zinc-100 pt-5 text-center dark:border-zinc-700">
                            <div><div class="text-xl font-semibold text-zinc-900 dark:text-white">128</div><div class="text-xs text-zinc-500">{{ __('views') }}</div></div>
                            <div><div class="text-xl font-semibold text-zinc-900 dark:text-white">12</div><div class="text-xs text-zinc-500">{{ __('companies') }}</div></div>
                            <div><div class="text-xl font-semibold text-zinc-900 dark:text-white">3</div><div class="text-xs text-zinc-500">{{ __('languages') }}</div></div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- Features --}}
            <section id="features" class="border-t border-zinc-200 bg-zinc-50 py-16 dark:border-zinc-800 dark:bg-zinc-950/40">
                <div class="mx-auto max-w-6xl px-6">
                    <h2 class="text-2xl font-semibold tracking-tight text-zinc-900 dark:text-white">{{ __('Everything your CV needs') }}</h2>
                    <p class="mt-2 max-w-2xl text-zinc-600 dark:text-zinc-400">{{ __('From the first draft to the moment a company opens it.') }}</p>

                    @php
                        $features = [
                            ['icon' => 'document-text', 'title' => __('Europass structure'), 'text' => __('Sections in the familiar Europass order and 5 ready-made templates, with PDF export.')],
                            ['icon' => 'language', 'title' => __('Three languages'), 'text' => __('Translate every field into Romanian, Russian and English, side by side, with a completion indicator.')],
                            ['icon' => 'link', 'title' => __('Your own public link'), 'text' => __('Publish the CV on a personal link, keep it link-only or fully private.')],
                            ['icon' => 'eye-slash', 'title' => __('You control privacy'), 'text' => __('Hide your email, phone, address or birth date. Hidden data never reaches the page.')],
                            ['icon' => 'envelope', 'title' => __('Send it by email'), 'text' => __('Send the CV to companies from the platform and see who opened it and how many times.')],
                            ['icon' => 'chart-bar', 'title' => __('Statistics'), 'text' => __('Views by day, by source and by language, without third-party tracking cookies.')],
                        ];
                    @endphp

                    <div class="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($features as $feature)
                            <div class="rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-800 dark:bg-zinc-900">
                                <div class="flex size-10 items-center justify-center rounded-lg bg-sky-50 text-sky-700 dark:bg-sky-950 dark:text-sky-400">
                                    <flux:icon :icon="$feature['icon']" variant="outline" class="size-5" />
                                </div>
                                <h3 class="mt-4 font-semibold text-zinc-900 dark:text-white">{{ $feature['title'] }}</h3>
                                <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">{{ $feature['text'] }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>

            {{-- How it works --}}
            <section id="how-it-works" class="py-16">
                <div class="mx-auto max-w-6xl px-6">
                    <h2 class="text-2xl font-semibold tracking-tight text-zinc-900 dark:text-white">{{ __('How it works') }}</h2>
                    <ol class="mt-10 grid gap-6 md:grid-cols-3">
                        @foreach ([
                            [__('Create an account'), __('Sign up with your email and confirm it. Two-factor authentication is available.')],
                            [__('Fill in your CV'), __('Add your experience, education, languages and skills, then translate them.')],
                            [__('Share and follow'), __('Publish the link or send it to companies, then follow the views in your dashboard.')],
                        ] as $index => [$stepTitle, $stepText])
                            <li class="flex gap-4">
                                <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-zinc-900 text-sm font-semibold text-white dark:bg-white dark:text-zinc-900">{{ $index + 1 }}</span>
                                <div>
                                    <h3 class="font-semibold text-zinc-900 dark:text-white">{{ $stepTitle }}</h3>
                                    <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">{{ $stepText }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </section>

            {{-- Latest job postings (docs/PLAN.md Faza 9) --}}
            <section id="jobs" class="border-t border-zinc-200 bg-zinc-50 py-16 dark:border-zinc-800 dark:bg-zinc-950/40" data-test="home-jobs">
                <div class="mx-auto max-w-6xl px-6">
                    <div class="flex flex-wrap items-end justify-between gap-4">
                        <div>
                            <h2 class="text-3xl font-semibold tracking-tight text-zinc-900 dark:text-white">{{ __('Latest job postings') }}</h2>
                            <p class="mt-2 text-zinc-600 dark:text-zinc-400">{{ __('Open positions from companies on the platform.') }}</p>
                        </div>
                        <flux:button variant="ghost" icon-trailing="arrow-right" :href="route('jobs.index', app()->getLocale())" data-test="home-jobs-all">{{ __('All job postings') }}</flux:button>
                    </div>

                    @if ($latestJobs->isEmpty())
                        <p class="mt-8 rounded-xl border border-dashed border-zinc-300 p-8 text-center text-zinc-500 dark:border-zinc-700" data-test="home-jobs-empty">{{ __('No job postings yet.') }}</p>
                    @else
                        <ul class="mt-8 grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                            @foreach ($latestJobs as $job)
                                <li class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-800" data-test="home-job-item">
                                    <h3 class="font-semibold">
                                        <a href="{{ route('jobs.show', ['locale' => app()->getLocale(), 'job' => $job->id]) }}" class="hover:underline">{{ $job->text('title', app()->getLocale()) }}</a>
                                    </h3>
                                    <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">{{ $job->company->name }}</p>
                                    <div class="mt-3 flex flex-wrap gap-2 text-xs">
                                        @if ($job->location)
                                            <flux:badge size="sm">{{ $job->location }}</flux:badge>
                                        @endif
                                        <flux:badge size="sm">{{ $job->remote->label() }}</flux:badge>
                                        @if ($job->employment_type)
                                            <flux:badge size="sm">{{ $job->employment_type->label() }}</flux:badge>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </section>

            {{-- Companies --}}
            <section id="companies" class="border-t border-zinc-200 py-16 dark:border-zinc-800">
                <div class="mx-auto flex max-w-6xl flex-col gap-8 px-6 lg:flex-row lg:items-center lg:justify-between">
                    <div class="max-w-2xl">
                        <h2 class="text-2xl font-semibold tracking-tight text-zinc-900 dark:text-white">{{ __('For companies') }}</h2>
                        <p class="mt-2 text-zinc-600 dark:text-zinc-400">
                            {{ __('Publish job openings from the interface or straight from your own systems through the API, in three languages.') }}
                        </p>
                    </div>
                    @guest
                        @if (Route::has('register'))
                            <flux:button :href="route('register', ['type' => 'company'])" data-test="home-register-company-link" wire:navigate icon-trailing="arrow-right">
                                {{ __('Create a company account') }}
                            </flux:button>
                        @endif
                    @endguest
                </div>
            </section>
        </main>

        <footer class="border-t border-zinc-200 py-8 text-sm text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
            <div class="mx-auto flex max-w-6xl flex-col gap-2 px-6 sm:flex-row sm:items-center sm:justify-between">
                <p>© {{ now()->year }} {{ config('app.name', 'Laravel') }} · {{ __('Open-source project under the MIT license') }}</p>
                <nav class="flex flex-wrap gap-4">
                    <a href="{{ route('legal.privacy', ['locale' => app()->getLocale()]) }}" class="hover:text-zinc-900 dark:hover:text-white">{{ __('Privacy policy') }}</a>
                    <a href="{{ route('legal.terms', ['locale' => app()->getLocale()]) }}" class="hover:text-zinc-900 dark:hover:text-white">{{ __('Terms of use') }}</a>
                    <a href="https://github.com/vadikonline1/resume" class="hover:text-zinc-900 dark:hover:text-white" target="_blank" rel="noopener">GitHub</a>
                </nav>
            </div>
        </footer>

        @fluxScripts
    </body>
</html>
