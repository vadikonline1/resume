@props(['mode' => 'private'])

@php($badge = match ($mode) {
    'public' => ['color' => 'green', 'icon' => 'globe-alt', 'label' => __('Public')],
    'link_only' => ['color' => 'blue', 'icon' => 'link', 'label' => __('Link only')],
    default => ['color' => 'zinc', 'icon' => 'lock-closed', 'label' => __('Private')],
})
<flux:badge size="sm" :color="$badge['color']" :icon="$badge['icon']" data-test="resume-mode" data-mode="{{ $mode }}" {{ $attributes }}>{{ $badge['label'] }}</flux:badge>
