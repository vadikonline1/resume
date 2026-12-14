<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
        <title>{{ $title }} · {{ config('app.name') }}</title>
    </head>
    <body class="min-h-screen bg-neutral-100 antialiased dark:bg-linear-to-b dark:from-neutral-950 dark:to-neutral-900">
        <div class="absolute end-4 top-4">
            <x-locale-switcher />
        </div>

        <main class="mx-auto flex max-w-3xl flex-col gap-6 px-6 py-16">
            <a href="{{ route('home.localized', ['locale' => app()->getLocale()]) }}" class="text-sm text-zinc-500 underline dark:text-zinc-400" wire:navigate>
                ← {{ config('app.name') }}
            </a>

            <article class="space-y-4 rounded-xl border bg-white p-8 text-sm leading-6 text-stone-800 shadow-xs dark:border-stone-800 dark:bg-stone-950 dark:text-stone-200 [&_h1]:text-2xl [&_h1]:font-semibold [&_h2]:mt-8 [&_h2]:text-lg [&_h2]:font-semibold [&_h3]:mt-6 [&_h3]:font-semibold [&_ul]:list-disc [&_ul]:ps-6 [&_ol]:list-decimal [&_ol]:ps-6 [&_a]:underline">
                {!! $content !!}
            </article>

            <p class="text-xs text-zinc-500 dark:text-zinc-400">
                {{ __('Last updated') }}: {{ \Illuminate\Support\Carbon::createFromTimestamp($updatedAt)->toDateString() }}
                ·
                <a class="underline" href="{{ route('legal.'.$otherDocument, ['locale' => $locale]) }}">
                    {{ $otherDocument === 'privacy' ? __('Privacy policy') : __('Terms of use') }}
                </a>
            </p>
        </main>

        @fluxScripts
    </body>
</html>
