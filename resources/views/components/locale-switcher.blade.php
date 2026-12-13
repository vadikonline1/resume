@props(['align' => 'end', 'position' => 'bottom'])

@php($current = \App\Enums\Locale::tryFrom(app()->getLocale()) ?? \App\Enums\Locale::default())

<flux:dropdown :position="$position" :align="$align" {{ $attributes }}>
    <flux:button variant="ghost" size="sm" icon="language" icon:trailing="chevron-down" data-test="locale-switcher" :aria-label="__('Language')">
        {{ strtoupper($current->value) }}
    </flux:button>

    <flux:menu>
        @foreach (\App\Enums\Locale::cases() as $locale)
            <flux:menu.item
                :href="route('locale.switch', $locale->value)"
                :icon="$locale === $current ? 'check' : null"
                data-test="locale-{{ $locale->value }}"
                lang="{{ $locale->value }}"
            >
                {{ $locale->nativeName() }}
            </flux:menu.item>
        @endforeach
    </flux:menu>
</flux:dropdown>
