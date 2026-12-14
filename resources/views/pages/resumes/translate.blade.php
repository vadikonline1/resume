<?php

use App\Enums\Locale;
use App\Models\Resume;
use App\Resumes\ResumeTranslations;
use App\Support\RichText;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Editorul de traduceri (docs/PLAN.md §7): limba sursă alături de limba țintă pe fiecare câmp,
 * procentul de completare per limbă și ce se afișează pentru câmpurile netraduse.
 * Fiecare câmp se salvează când iese focusul din el.
 */
new class extends Component {
    #[Locked]
    public int $resumeId;

    public string $sourceLocale = '';

    public string $targetLocale = '';

    public bool $onlyMissing = false;

    public string $fallback = 'default';

    /** @var array<string, string> textele în limba țintă, după cheia câmpului */
    public array $values = [];

    /** @var list<string> câmpurile atinse acum: rămân vizibile în filtrul „doar netraduse” */
    public array $touched = [];

    public function mount(Resume $resume): void
    {
        $this->authorize('update', $resume);

        $this->resumeId = $resume->id;
        $this->fallback = $resume->translation_fallback;
        $this->sourceLocale = $resume->default_locale;

        $requested = (string) request()->query('lang');
        $others = array_values(array_diff($resume->locales(), [$resume->default_locale]));
        $this->targetLocale = in_array($requested, $others, true) ? $requested : ($others[0] ?? $resume->default_locale);

        $this->loadValues();
    }

    public function rendering(\Illuminate\View\View $view): void
    {
        $view->title(__('Translations').' – '.$this->resume->title);
    }

    #[Computed]
    public function resume(): Resume
    {
        $resume = Resume::with(['personal', 'sections.items'])->findOrFail($this->resumeId);
        $this->authorize('update', $resume);

        return $resume;
    }

    /**
     * @return list<array{key: string, group_key: string, group: string, label: string, model: mixed, field: string, multiline: bool, max: int}>
     */
    #[Computed]
    public function fields(): array
    {
        return ResumeTranslations::fields($this->resume);
    }

    public function updatedSourceLocale(): void
    {
        $this->normalizeLocales('source');
    }

    public function updatedTargetLocale(): void
    {
        $this->normalizeLocales('target');
        $this->touched = [];
        $this->loadValues();
    }

    public function updatedOnlyMissing(): void
    {
        $this->touched = [];
    }

    public function swap(): void
    {
        [$this->sourceLocale, $this->targetLocale] = [$this->targetLocale, $this->sourceLocale];
        $this->touched = [];
        $this->loadValues();
    }

    public function updatedValues(mixed $value, string $key): void
    {
        $this->resetValidation('values.'.$key);
        $field = ResumeTranslations::find($this->fields, $key);
        abort_if($field === null, 404);

        $value = trim(is_string($value) ? $value : '');
        // Descrierile vin din editorul WYSIWYG: se păstrează doar HTML-ul permis, iar limita e pe text.
        $value = $field['multiline'] ? RichText::clean($value) : $value;
        $length = mb_strlen($field['multiline'] ? RichText::plain($value) : $value);
        $this->touched = array_values(array_unique([...$this->touched, $key]));

        if ($length > $field['max']) {
            $this->addError('values.'.$key, __('validation.max.string', ['attribute' => mb_strtolower($field['label']), 'max' => $field['max']]));

            return;
        }

        if ($value === '' && $this->targetLocale === $this->resume->default_locale && ResumeTranslations::isRequired($field)) {
            $this->addError('values.'.$key, __('validation.required', ['attribute' => mb_strtolower($field['label'])]));
            $this->values[$key] = ResumeTranslations::value($field, $this->targetLocale);

            return;
        }

        // Câmpurile pe un rând se salvează fără HTML (șabloanele le afișează escapat).
        $value = $field['multiline'] ? $value : trim(strip_tags($value));
        ResumeTranslations::save($this->resume, $field, $this->targetLocale, $value);
        $this->values[$key] = $value;
        $this->refreshResume();
    }

    public function copySource(string $key): void
    {
        $field = ResumeTranslations::find($this->fields, $key);
        abort_if($field === null, 404);

        $this->values[$key] = ResumeTranslations::value($field, $this->sourceLocale);
        $this->updatedValues($this->values[$key], $key);
    }

    public function updatedFallback(string $value): void
    {
        if (! in_array($value, Resume::TRANSLATION_FALLBACKS, true)) {
            $this->fallback = $this->resume->translation_fallback;

            return;
        }

        $this->resume->update(['translation_fallback' => $value]);
        $this->refreshResume();

        Flux::toast(variant: 'success', text: $value === 'hide'
            ? __('Untranslated fields are now hidden in the other languages.')
            : __('Untranslated fields now show the main language text.'));
    }

    private function normalizeLocales(string $changed): void
    {
        $locales = $this->resume->locales();

        // O limbă neactivată: sursa trece pe limba principală, ținta pe prima altă limbă.
        if (! in_array($this->sourceLocale, $locales, true)) {
            $this->sourceLocale = $this->resume->default_locale;
        }
        if (! in_array($this->targetLocale, $locales, true)) {
            $this->targetLocale = array_values(array_diff($locales, [$this->sourceLocale]))[0] ?? $this->resume->default_locale;
        }

        // Sursa și ținta diferite: dacă le-a făcut egale, cealaltă trece pe prima limbă rămasă.
        if ($this->sourceLocale === $this->targetLocale && count($locales) > 1) {
            $other = array_values(array_diff($locales, [$this->sourceLocale]))[0];
            $changed === 'source' ? $this->targetLocale = $other : $this->sourceLocale = $other;

            if ($changed === 'source') {
                $this->loadValues();
            }
        }
    }

    private function loadValues(): void
    {
        $this->resetValidation();
        $this->values = [];

        foreach ($this->fields as $field) {
            $this->values[$field['key']] = ResumeTranslations::value($field, $this->targetLocale);
        }
    }

    private function refreshResume(): void
    {
        unset($this->resume, $this->fields);
    }
}; ?>

@php
    $resume = $this->resume;
    $completion = ResumeTranslations::completion($resume);
    $hasOthers = count($resume->locales()) > 1;
    $rows = collect($this->fields)
        ->map(fn ($field) => $field + ['source' => ResumeTranslations::value($field, $sourceLocale), 'saved' => ResumeTranslations::value($field, $targetLocale)])
        // Câmpurile goale în ambele limbi nu au ce traduce (ex. titlul standard al unei secțiuni).
        ->filter(fn ($row) => $row['source'] !== '' || $row['saved'] !== '' || in_array($row['key'], $touched, true))
        ->filter(fn ($row) => ! $onlyMissing || $row['saved'] === '' || in_array($row['key'], $touched, true))
        ->groupBy('group_key', preserveKeys: true);
    $sourceName = Locale::from($sourceLocale)->nativeName();
    $targetName = Locale::from($targetLocale)->nativeName();
@endphp
<div class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <flux:breadcrumbs class="mb-1">
                <flux:breadcrumbs.item :href="route('resumes.index')" wire:navigate>{{ __('My CVs') }}</flux:breadcrumbs.item>
                <flux:breadcrumbs.item :href="route('resumes.edit', $resume)" wire:navigate>{{ $resume->title }}</flux:breadcrumbs.item>
                <flux:breadcrumbs.item>{{ __('Translations') }}</flux:breadcrumbs.item>
            </flux:breadcrumbs>
            <flux:heading size="xl" level="1">{{ __('Translations') }}</flux:heading>
            <flux:subheading>{{ __('Translate your CV text field by field, with the original next to it. Each field is saved when you leave it.') }}</flux:subheading>
        </div>
        <flux:button size="sm" icon="pencil-square" :href="route('resumes.edit', $resume)" wire:navigate data-test="back-to-editor">{{ __('Back to editor') }}</flux:button>
    </div>

    {{-- Completare per limbă --}}
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3" data-test="completion">
        @foreach ($resume->locales() as $code)
            @php($percent = $completion[$code])
            <div class="min-w-0 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" wire:key="completion-{{ $code }}" data-test="completion-{{ $code }}">
                <div class="mb-2 flex items-center justify-between gap-2">
                    <flux:text class="truncate font-medium text-zinc-900 dark:text-white">{{ Locale::from($code)->nativeName() }}</flux:text>
                    <span class="text-sm font-semibold tabular-nums" data-test="completion-value">{{ strtoupper($code) }}: {{ $percent }}%</span>
                </div>
                <div class="h-2 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percent }}" aria-label="{{ Locale::from($code)->nativeName() }}">
                    <div @class(['h-full rounded-full', 'bg-green-600' => $percent === 100, 'bg-blue-600' => $percent < 100]) style="width: {{ $percent }}%"></div>
                </div>
                <flux:text size="sm" class="mt-2">{{ $code === $resume->default_locale ? __('Main language') : ($percent === 100 ? __('Fully translated') : __('Translation in progress')) }}</flux:text>
            </div>
        @endforeach
    </div>

    @unless ($hasOthers)
        <flux:callout icon="language" color="blue" data-test="no-languages">
            <flux:callout.heading>{{ __('Your CV has only one language') }}</flux:callout.heading>
            <flux:callout.text>{{ __('Add Romanian, Russian or English in the CV settings, then come back here to translate it.') }}</flux:callout.text>
            <x-slot name="actions">
                <flux:button size="sm" :href="route('resumes.edit', $resume)" wire:navigate>{{ __('Open the editor') }}</flux:button>
            </x-slot>
        </flux:callout>
    @else
        {{-- Alegerea limbilor și setări --}}
        <div class="flex flex-col gap-4 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <div class="flex flex-wrap items-end gap-3">
                <flux:select wire:model.live="sourceLocale" :label="__('From')" class="w-44" data-test="source-locale">
                    @foreach ($resume->locales() as $code)
                        <flux:select.option :value="$code">{{ Locale::from($code)->nativeName() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:button icon="arrows-right-left" wire:click="swap" :aria-label="__('Swap languages')" data-test="swap-locales" />
                <flux:select wire:model.live="targetLocale" :label="__('To')" class="w-44" data-test="target-locale">
                    @foreach ($resume->locales() as $code)
                        <flux:select.option :value="$code">{{ Locale::from($code)->nativeName() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <div class="pb-2">
                    <flux:switch wire:model.live="onlyMissing" :label="__('Only untranslated')" align="left" data-test="only-missing" />
                </div>
            </div>
            <flux:radio.group wire:model.live="fallback" :label="__('When a field is not translated')" data-test="fallback">
                <flux:radio value="default" :label="__('Show the main language text')" :description="__('Visitors see the original text instead of an empty field.')" data-test="fallback-default" />
                <flux:radio value="hide" :label="__('Hide it')" :description="__('The field does not appear in that language. Entries without a translated title are hidden.')" data-test="fallback-hide" />
            </flux:radio.group>
        </div>

        @if ($rows->isEmpty())
            <div class="flex flex-col items-center gap-2 rounded-xl border border-dashed border-zinc-300 p-8 text-center dark:border-zinc-600" data-test="nothing-to-translate">
                <flux:icon.check-circle class="size-8 text-green-600" />
                <flux:heading>{{ $onlyMissing ? __('Everything is translated') : __('Nothing to translate yet') }}</flux:heading>
                <flux:text>{{ $onlyMissing ? __('Turn off the filter to review the translations.') : __('Fill in the CV in the main language first.') }}</flux:text>
            </div>
        @endif

        <div class="flex flex-col gap-6" data-test="translation-fields">
            @foreach ($rows as $groupKey => $groupRows)
                <div class="rounded-xl border border-zinc-200 dark:border-zinc-700" wire:key="group-{{ $groupKey }}" data-test="translation-group">
                    <div class="border-b border-zinc-200 px-5 py-3 dark:border-zinc-700">
                        <flux:heading>{{ $groupRows->first()['group'] }}</flux:heading>
                    </div>
                    <div class="hidden grid-cols-2 gap-4 px-5 pt-3 text-xs font-medium uppercase tracking-wide text-zinc-500 md:grid">
                        <span>{{ $sourceName }}</span>
                        <span>{{ $targetName }}</span>
                    </div>
                    <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($groupRows as $row)
                            <div class="grid grid-cols-1 gap-3 px-5 py-4 md:grid-cols-2 md:gap-4" wire:key="row-{{ $row['key'] }}" data-test="translation-row" data-key="{{ $row['key'] }}">
                                <div class="min-w-0">
                                    <flux:text size="sm" class="mb-1 font-medium">{{ $row['label'] }} <span class="font-normal text-zinc-400 md:hidden">· {{ $sourceName }}</span></flux:text>
                                    @if ($row['source'] !== '')
                                        @if ($row['multiline'])
                                            <div class="rich-text-view break-words rounded-lg bg-zinc-50 px-3 py-2 text-sm text-zinc-800 dark:bg-zinc-800 dark:text-zinc-200" data-test="source-text">{!! RichText::toHtml($row['source']) !!}</div>
                                        @else
                                            <p class="whitespace-pre-line break-words rounded-lg bg-zinc-50 px-3 py-2 text-sm text-zinc-800 dark:bg-zinc-800 dark:text-zinc-200" data-test="source-text">{{ $row['source'] }}</p>
                                        @endif
                                    @else
                                        <p class="rounded-lg bg-zinc-50 px-3 py-2 text-sm italic text-zinc-400 dark:bg-zinc-800" data-test="source-empty">{{ __('(empty)') }}</p>
                                    @endif
                                </div>
                                <div class="min-w-0">
                                    <div class="mb-1 flex items-center justify-between gap-2">
                                        <flux:text size="sm" class="font-medium">{{ $row['label'] }} <span class="font-normal text-zinc-400 md:hidden">· {{ $targetName }}</span></flux:text>
                                        <div class="flex items-center gap-1">
                                            @if ($row['saved'] === '')
                                                <flux:badge size="sm" color="amber" data-test="row-missing">{{ __('Not translated') }}</flux:badge>
                                            @endif
                                            @if ($row['source'] !== '')
                                                <flux:button size="xs" variant="ghost" icon="document-duplicate" wire:click="copySource('{{ $row['key'] }}')" :tooltip="__('Copy the original')" :aria-label="__('Copy the original')" data-test="copy-source" />
                                            @endif
                                        </div>
                                    </div>
                                    @if ($row['multiline'])
                                        <x-rich-text wire:model="values.{{ $row['key'] }}" :live="true" :show-error="false" wire:key="rich-{{ $row['key'] }}-{{ $targetLocale }}" data-test="target-input" />
                                    @else
                                        <flux:input wire:model.live.blur="values.{{ $row['key'] }}" :aria-label="$row['label'].' ('.$targetName.')'" maxlength="{{ $row['max'] }}" data-test="target-input" />
                                    @endif
                                    <flux:error name="values.{{ $row['key'] }}" />
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    @endunless
</div>
