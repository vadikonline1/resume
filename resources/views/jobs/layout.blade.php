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
        <x-public-header
            :current="'jobs'"
            :links="[
                ['key' => 'jobs', 'href' => route('jobs.index', ['locale' => $currentLocale]), 'label' => __('Job postings')],
            ]"
        />

        <main class="mx-auto w-full max-w-5xl px-4 py-8 sm:px-6">
            @yield('content')
        </main>

        <footer class="border-t border-zinc-200 py-6 text-center text-xs text-zinc-500 dark:border-zinc-800">
            <a href="{{ route('home', ['locale' => $currentLocale]) }}" class="hover:underline">{{ config('app.name') }}</a>
        </footer>

        @fluxScripts
    </body>
</html>
