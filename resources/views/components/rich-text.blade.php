{{--
    Editor WYSIWYG (Trix, încărcat la nevoie) legat de o proprietate Livewire.
    Folosire: <x-rich-text wire:model="item.description" :label="..." />
    Cu :live="true" valoarea se trimite la server când editorul pierde focusul (ex. pagina de traduceri).
    Serverul curăță HTML-ul (App\Support\RichText::clean).
--}}
@props(['label' => null, 'description' => null, 'live' => false, 'placeholder' => null, 'showError' => true])
@php
    $model = $attributes->wire('model')->value();
    $id = 'rt-'.substr(md5($model.'|'.microtime()), 0, 10);
@endphp
<div {{ $attributes->whereDoesntStartWith('wire:model')->class('flex min-w-0 flex-col gap-2') }}>
    @if ($label)
        <flux:label for="{{ $id }}-editor">{{ $label }}</flux:label>
    @endif
    <div wire:ignore x-data="richText(@js($model), @js((bool) $live))" class="rich-text">
        <input id="{{ $id }}" type="hidden">
        <trix-editor x-ref="editor" id="{{ $id }}-editor" input="{{ $id }}" role="textbox" aria-multiline="true"
            @if ($placeholder) placeholder="{{ $placeholder }}" @endif
            class="trix-content min-h-28 rounded-lg border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-800 shadow-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-zinc-400 dark:border-white/10 dark:bg-white/10 dark:text-zinc-200"></trix-editor>
    </div>
    @if ($description)
        <flux:text size="sm">{{ $description }}</flux:text>
    @endif
    @if ($showError)
        <flux:error :name="$model" />
    @endif
</div>
