<div class="grid gap-4 md:grid-cols-3" data-test="dashboard-person">
    @foreach ([
        ['icon' => 'document-text', 'title' => __('My CVs'), 'text' => __('Build your Europass-style CV with sections, templates and live preview.')],
        ['icon' => 'language', 'title' => __('Translations'), 'text' => __('Translate your CV into Romanian, Russian and English.')],
        ['icon' => 'chart-bar', 'title' => __('Statistics'), 'text' => __('See how many people viewed your CV and where they came from.')],
    ] as $card)
        <div class="flex flex-col gap-2 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <flux:icon :name="$card['icon']" class="size-6 text-zinc-500" />
            <flux:heading>{{ $card['title'] }}</flux:heading>
            <flux:text>{{ $card['text'] }}</flux:text>
            <flux:badge size="sm" class="mt-auto self-start">{{ __('Coming soon') }}</flux:badge>
        </div>
    @endforeach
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
            <flux:icon.language variant="mini" class="text-zinc-400" />
            <span>{{ __('Interface language') }}: <flux:link :href="route('profile.edit')" wire:navigate>{{ \App\Enums\Locale::from(app()->getLocale())->nativeName() }}</flux:link></span>
        </li>
    </ul>
</div>
