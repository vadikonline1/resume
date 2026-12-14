{{--
    Cadrul paginilor publice cu anunțuri (docs/PLAN.md §10). Interfața e în limba din URL.
--}}
@php
    $currentLocale = app()->getLocale();
@endphp
<!DOCTYPE html>
<html lang="{{ $currentLocale }}">
    <head>
        @include('partials.head', ['title' => $pageTitle ?? __('Job postings')])
        <meta name="description" content="{{ $metaDescription ?? __('Open positions from companies, in Romanian, Russian and English.') }}" />
        @yield('head')
    </head>
    <body class="min-h-screen bg-zinc-50 text-zinc-800 antialiased dark:bg-zinc-900 dark:text-zinc-100">
        <header class="border-b border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
            <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-6">
                <x-app-logo href="{{ route('home', ['locale' => $currentLocale]) }}" />

                <nav class="flex flex-wrap items-center gap-2" aria-label="{{ __('Main') }}">
                    <flux:button variant="ghost" size="sm" :href="route('jobs.index', ['locale' => $currentLocale])" data-test="jobs-nav-list">{{ __('Job postings') }}</flux:button>
                    <x-locale-switcher />
                    @auth
                        <flux:button variant="primary" size="sm" :href="route('dashboard')" wire:navigate>{{ __('Dashboard') }}</flux:button>
                    @else
                        <flux:button variant="ghost" size="sm" :href="route('login')" wire:navigate>{{ __('Log in') }}</flux:button>
                    @endauth
                </nav>
            </div>
        </header>

        <main class="mx-auto w-full max-w-5xl px-4 py-8 sm:px-6">
            @yield('content')
        </main>

        <footer class="border-t border-zinc-200 py-6 text-center text-xs text-zinc-500 dark:border-zinc-800">
            <a href="{{ route('home', ['locale' => $currentLocale]) }}" class="hover:underline">{{ config('app.name') }}</a>
        </footer>

        @fluxScripts
    </body>
</html>
