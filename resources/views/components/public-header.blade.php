{{--
    Antetul paginilor publice (pagina de start și anunțurile). Pe ecrane înguste, linkurile și butoanele de cont
    stau într-un meniu, ca antetul să nu iasă din ecran (375px). Meniul e un <details>, deci funcționează fără JS.
--}}
@props([
    'links' => [],
    'current' => null,
    'testPrefix' => 'public',
])

<header class="relative border-b border-zinc-200 bg-white/80 backdrop-blur dark:border-zinc-800 dark:bg-zinc-900/80" data-test="public-header">
    <div class="mx-auto flex max-w-6xl items-center justify-between gap-2 px-4 py-3 sm:px-6">
        <x-app-logo :href="route('home')" wire:navigate class="min-w-0 shrink-0" />

        <nav class="hidden items-center gap-1 md:flex" aria-label="{{ __('Main') }}">
            @foreach ($links as $link)
                <a href="{{ $link['href'] }}" @class([
                    'px-3 py-2 text-sm hover:text-zinc-900 dark:hover:text-white',
                    'text-zinc-900 font-medium dark:text-white' => $link['key'] === $current,
                    'text-zinc-600 dark:text-zinc-400' => $link['key'] !== $current,
                ]) data-test="public-nav-{{ $link['key'] }}">{{ $link['label'] }}</a>
            @endforeach
        </nav>

        <div class="flex items-center gap-2">
            <x-locale-switcher />

            <div class="hidden items-center gap-2 md:flex">
                @auth
                    <flux:button variant="primary" size="sm" :href="route('dashboard')" wire:navigate data-test="{{ $testPrefix }}-dashboard-link">{{ __('Dashboard') }}</flux:button>
                @else
                    <flux:button variant="ghost" size="sm" :href="route('login')" wire:navigate data-test="{{ $testPrefix }}-login-link">{{ __('Log in') }}</flux:button>
                    @if (Route::has('register'))
                        <flux:button variant="primary" size="sm" :href="route('register')" wire:navigate data-test="{{ $testPrefix }}-register-link">{{ __('Create account') }}</flux:button>
                    @endif
                @endauth
            </div>

            <details class="group relative md:hidden" data-test="public-menu">
                <summary class="flex size-9 cursor-pointer list-none items-center justify-center rounded-md text-zinc-700 hover:bg-zinc-100 dark:text-zinc-200 dark:hover:bg-zinc-800 [&::-webkit-details-marker]:hidden" aria-label="{{ __('Menu') }}">
                    <flux:icon name="bars-3" class="size-5 group-open:hidden" />
                    <flux:icon name="x-mark" class="hidden size-5 group-open:block" />
                </summary>
                <div class="absolute end-0 top-full z-50 mt-2 w-64 max-w-[calc(100vw-2rem)] rounded-xl border border-zinc-200 bg-white p-2 shadow-lg dark:border-zinc-700 dark:bg-zinc-800">
                    <nav class="flex flex-col" aria-label="{{ __('Main') }}">
                        @foreach ($links as $link)
                            <a href="{{ $link['href'] }}" class="rounded-lg px-3 py-2.5 text-sm text-zinc-800 hover:bg-zinc-100 dark:text-zinc-100 dark:hover:bg-zinc-700">{{ $link['label'] }}</a>
                        @endforeach
                    </nav>
                    <div class="my-2 border-t border-zinc-200 dark:border-zinc-700"></div>
                    <div class="flex flex-col gap-2 p-1">
                        @auth
                            <flux:button variant="primary" :href="route('dashboard')" wire:navigate>{{ __('Dashboard') }}</flux:button>
                        @else
                            <flux:button variant="primary" :href="route('register')" wire:navigate>{{ __('Create account') }}</flux:button>
                            <flux:button variant="ghost" :href="route('login')" wire:navigate>{{ __('Log in') }}</flux:button>
                        @endauth
                    </div>
                </div>
            </details>
        </div>
    </div>
</header>
