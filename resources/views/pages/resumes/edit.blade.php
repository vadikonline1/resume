<?php

use App\Enums\LanguageLevel;
use App\Enums\Locale;
use App\Enums\ResumeSectionType;
use App\Enums\SkillLevel;
use App\Livewire\Forms\ResumeItemForm;
use App\Livewire\Forms\ResumePersonalForm;
use App\Models\Resume;
use App\Models\ResumeItem;
use App\Models\ResumePersonal;
use App\Models\ResumeSection;
use App\Resumes\ResumeTemplates;
use App\Support\ResumePhotoProcessor;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

new class extends Component {
    use WithFileUploads;

    #[Locked]
    public int $resumeId;

    public string $editLocale = '';

    // Setări CV
    public string $title = '';

    public string $slug = '';

    public string $defaultLocale = '';

    /** @var list<string> */
    public array $enabledLocales = [];

    public string $translationFallback = 'default';

    public ResumePersonalForm $personal;

    public ResumeItemForm $item;

    /** @var TemporaryUploadedFile|null */
    public $photo = null;

    public string $newSectionType = '';

    public string $newSectionTitle = '';

    public ?int $renamingSectionId = null;

    public string $sectionTitle = '';

    public function mount(Resume $resume): void
    {
        $this->authorize('update', $resume);

        $this->resumeId = $resume->id;
        $this->editLocale = $resume->default_locale;
        $this->fillSettings($resume);
        $this->personal->fillFrom($this->personalModel($resume), $this->editLocale);
    }

    public function rendering(\Illuminate\View\View $view): void
    {
        $view->title($this->resume->title);
    }

    #[Computed]
    public function resume(): Resume
    {
        $resume = Resume::with(['personal', 'sections.items'])->findOrFail($this->resumeId);
        $this->authorize('update', $resume);

        // Relația inversă, ca elementele să găsească limba implicită fără interogări în plus.
        foreach ($resume->sections as $section) {
            $section->setRelation('resume', $resume);
            $section->items->each->setRelation('section', $section);
        }

        return $resume;
    }

    /**
     * Tipurile de secțiune care se mai pot adăuga (cele unice care lipsesc + secțiunea personalizată).
     *
     * @return list<ResumeSectionType>
     */
    #[Computed]
    public function availableSectionTypes(): array
    {
        $used = $this->resume->sections->map(fn (ResumeSection $section) => $section->type)->all();

        return array_values(array_filter(
            ResumeSectionType::cases(),
            fn (ResumeSectionType $type) => $type->isRepeatable() || ! in_array($type, $used, true),
        ));
    }

    // ---- Limbă de editare și setări ----

    public function updatedEditLocale(string $value): void
    {
        if (! in_array($value, $this->resume->enabled_locales, true)) {
            $this->editLocale = $this->resume->default_locale;
        }

        $this->personal->fillFrom($this->personalModel($this->resume), $this->editLocale);
        $this->resetValidation();
    }

    public function saveSettings(): void
    {
        $resume = $this->resume;

        $this->slug = strtolower(trim($this->slug));
        $data = $this->validate([
            'title' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'min:3', 'max:80', 'regex:'.Resume::SLUG_PATTERN, Rule::unique('resumes', 'slug')->ignore($resume->id)],
            'defaultLocale' => ['required', Rule::in(Locale::values())],
            'enabledLocales' => ['required', 'array', 'min:1'],
            'enabledLocales.*' => [Rule::in(Locale::values())],
            'translationFallback' => ['required', Rule::in(Resume::TRANSLATION_FALLBACKS)],
        ], [], [
            'title' => __('CV name'),
            'slug' => __('public address'),
            'defaultLocale' => __('main language'),
            'enabledLocales' => __('CV languages'),
        ]);

        $enabled = array_values(array_unique([$data['defaultLocale'], ...$data['enabledLocales']]));

        $resume->update([
            'title' => $data['title'],
            'slug' => $data['slug'],
            'default_locale' => $data['defaultLocale'],
            'enabled_locales' => array_values(array_intersect(Locale::values(), $enabled)),
            'translation_fallback' => $data['translationFallback'],
        ]);

        $this->refreshResume();
        $this->fillSettings($this->resume);

        if (! in_array($this->editLocale, $this->resume->enabled_locales, true)) {
            $this->editLocale = $this->resume->default_locale;
            $this->personal->fillFrom($this->personalModel($this->resume), $this->editLocale);
        }

        Flux::modal('resume-settings')->close();
        Flux::toast(variant: 'success', text: __('Settings saved.'));
    }

    // ---- Șablon ----

    public function chooseTemplate(string $key): void
    {
        abort_unless(ResumeTemplates::exists($key), 422);

        $resume = $this->resume;
        $resume->update([
            'template_key' => $key,
            'template_color' => ResumeTemplates::color($key, $resume->template_color),
        ]);
        $this->refreshResume();
    }

    public function chooseColor(string $color): void
    {
        $resume = $this->resume;
        abort_unless(in_array($color, ResumeTemplates::colors($resume->template_key), true), 422);

        $resume->update(['template_color' => $color]);
        $this->refreshResume();
    }

    // ---- Date personale și fotografie ----

    public function addLink(): void
    {
        $this->personal->addLink();
    }

    public function removeLink(int $index): void
    {
        $this->personal->removeLink($index);
    }

    public function savePersonal(): void
    {
        $this->personal->saveTo($this->personalModel($this->resume), $this->editLocale);
        $this->touchResume();

        Flux::toast(variant: 'success', text: __('Personal details saved.'));
    }

    public function updatedPhoto(): void
    {
        $this->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.config('resumes.photo.max_upload_kb'), 'dimensions:min_width=100,min_height=100,max_width=8000,max_height=8000'],
        ], [], ['photo' => __('photo')]);

        $resume = $this->resume;
        $old = $resume->photo_path;

        try {
            $path = app(ResumePhotoProcessor::class)->store($this->photo->getRealPath());
        } catch (\InvalidArgumentException) {
            $this->addError('photo', __('The photo could not be processed. Use a JPG, PNG or WebP image.'));

            return;
        } finally {
            $this->photo?->delete();
            $this->photo = null;
        }

        $resume->forceFill(['photo_path' => $path])->save();

        if ($old) {
            Storage::disk('local')->delete($old);
        }

        $this->refreshResume();
        Flux::toast(variant: 'success', text: __('Photo updated.'));
    }

    public function removePhoto(): void
    {
        $resume = $this->resume;

        if ($resume->photo_path) {
            Storage::disk('local')->delete($resume->photo_path);
            $resume->forceFill(['photo_path' => null])->save();
        }

        $this->refreshResume();
        Flux::toast(text: __('Photo removed.'));
    }

    // ---- Secțiuni ----

    public function addSection(): void
    {
        $allowed = array_map(fn (ResumeSectionType $type) => $type->value, $this->availableSectionTypes);

        $this->validate([
            'newSectionType' => ['required', Rule::in($allowed)],
            'newSectionTitle' => [Rule::requiredIf($this->newSectionType === ResumeSectionType::Custom->value), 'nullable', 'string', 'max:100'],
        ], [], ['newSectionType' => __('section type'), 'newSectionTitle' => __('section title')]);

        $this->resume->addSection(ResumeSectionType::from($this->newSectionType), trim($this->newSectionTitle), $this->editLocale);
        $this->reset('newSectionType', 'newSectionTitle');
        $this->refreshResume();

        Flux::modal('add-section')->close();
        Flux::toast(variant: 'success', text: __('Section added.'));
    }

    public function toggleSection(int $sectionId): void
    {
        $section = $this->findSection($sectionId);
        $section->update(['is_visible' => ! $section->is_visible]);
        $this->refreshResume();
    }

    public function deleteSection(int $sectionId): void
    {
        $this->findSection($sectionId)->delete();
        $this->refreshResume();

        Flux::toast(text: __('Section deleted.'));
    }

    public function startRename(int $sectionId): void
    {
        $section = $this->findSection($sectionId);
        $this->renamingSectionId = $section->id;
        $this->sectionTitle = (string) $section->getTranslation('title', $this->editLocale, false);
        $this->resetValidation();

        Flux::modal('rename-section')->show();
    }

    public function renameSection(): void
    {
        $section = $this->findSection((int) $this->renamingSectionId);

        $this->validate([
            'sectionTitle' => [Rule::requiredIf($section->type === ResumeSectionType::Custom), 'nullable', 'string', 'max:100'],
        ], [], ['sectionTitle' => __('section title')]);

        $section->setTranslation('title', $this->editLocale, trim($this->sectionTitle));
        $section->save();

        $this->reset('renamingSectionId', 'sectionTitle');
        $this->refreshResume();

        Flux::modal('rename-section')->close();
    }

    /**
     * Apelat de wire:sort după drag & drop (sau de butoanele sus/jos).
     */
    public function sortSections(int $sectionId, int $position): void
    {
        $section = $this->findSection($sectionId);
        $this->reorder($this->resume->sections()->pluck('id')->all(), $section->id, $position, ResumeSection::class);
        $this->refreshResume();
    }

    // ---- Elemente ----

    public function newItem(int $sectionId): void
    {
        $section = $this->findSection($sectionId);

        if ($section->type->isSingleItem() && $section->items->isNotEmpty()) {
            $this->editItem($section->items->first()->id);

            return;
        }

        $this->item->start($section, null, $this->editLocale);
        Flux::modal('item-form')->show();
    }

    public function editItem(int $itemId): void
    {
        $item = $this->findItem($itemId);
        $this->item->start($item->section, $item, $this->editLocale);

        Flux::modal('item-form')->show();
    }

    public function saveItem(): void
    {
        $section = $this->findSection((int) $this->item->sectionId);

        if ($this->item->itemId) {
            $model = $this->findItem($this->item->itemId);
        } else {
            $model = new ResumeItem;
            $model->section_id = $section->id;
            $model->position = (int) $section->items()->max('position') + 1;
        }

        $this->item->saveTo($model, $this->editLocale);
        $this->touchResume();
        $this->refreshResume();

        Flux::modal('item-form')->close();
        Flux::toast(variant: 'success', text: __('Saved.'));
    }

    public function deleteItem(int $itemId): void
    {
        $this->findItem($itemId)->delete();
        $this->touchResume();
        $this->refreshResume();

        Flux::toast(text: __('Entry deleted.'));
    }

    public function sortItems(int $itemId, int $position): void
    {
        $item = $this->findItem($itemId);
        $ids = ResumeItem::where('section_id', $item->section_id)->orderBy('position')->orderBy('id')->pluck('id')->all();
        $this->reorder($ids, $item->id, $position, ResumeItem::class);
        $this->refreshResume();
    }

    // ---- Ajutătoare ----

    private function fillSettings(Resume $resume): void
    {
        $this->title = $resume->title;
        $this->slug = $resume->slug;
        $this->defaultLocale = $resume->default_locale;
        $this->enabledLocales = $resume->enabled_locales;
        $this->translationFallback = $resume->translation_fallback;
    }

    private function personalModel(Resume $resume): ResumePersonal
    {
        return $resume->personal ?? $resume->personal()->create([]);
    }

    private function findSection(int $id): ResumeSection
    {
        $section = $this->resume->sections->firstWhere('id', $id);
        abort_unless($section instanceof ResumeSection, 404);

        return $section;
    }

    private function findItem(int $id): ResumeItem
    {
        $item = $this->resume->sections->flatMap->items->firstWhere('id', $id);
        abort_unless($item instanceof ResumeItem, 404);

        return $item;
    }

    /**
     * @param  list<int>  $ids
     * @param  class-string<ResumeSection|ResumeItem>  $model
     */
    private function reorder(array $ids, int $movedId, int $position, string $model): void
    {
        $ids = array_values(array_diff($ids, [$movedId]));
        $position = max(0, min($position, count($ids)));
        array_splice($ids, $position, 0, [$movedId]);

        DB::transaction(function () use ($ids, $model): void {
            foreach ($ids as $index => $id) {
                $model::whereKey($id)->update(['position' => $index]);
            }
        });

        $this->touchResume();
    }

    private function touchResume(): void
    {
        $this->resume->touch();
    }

    private function refreshResume(): void
    {
        unset($this->resume, $this->availableSectionTypes);
    }
}; ?>

@php($resume = $this->resume)
<div class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <flux:breadcrumbs class="mb-1">
                <flux:breadcrumbs.item :href="route('resumes.index')" wire:navigate>{{ __('My CVs') }}</flux:breadcrumbs.item>
                <flux:breadcrumbs.item>{{ $resume->title }}</flux:breadcrumbs.item>
            </flux:breadcrumbs>
            <flux:heading size="xl" level="1" class="truncate" data-test="resume-heading">{{ $resume->title }}</flux:heading>
            <flux:text class="flex min-w-0 flex-wrap items-center gap-2">
                <x-resume-mode-badge :mode="$resume->mode()" />
                <x-resume-completion :resume="$resume" />
                <span class="block max-w-full truncate">{{ __('Public address') }}: <span class="font-mono" data-test="resume-slug">/cv/{{ $resume->slug }}</span></span>
            </flux:text>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <flux:button size="sm" icon="eye" :href="route('resumes.public', ['locale' => $editLocale, 'slug' => $resume->slug])" target="_blank" data-test="resume-view-public">{{ __('View as visitor') }}</flux:button>
            <flux:button size="sm" icon="shield-check" :href="route('resumes.privacy', $resume)" wire:navigate data-test="resume-privacy">{{ __('Privacy') }}</flux:button>
            <flux:button size="sm" icon="language" :href="route('resumes.translate', $resume)" wire:navigate data-test="resume-translate">{{ __('Translations') }}</flux:button>
            @if (count($resume->enabled_locales) > 1)
                <flux:select wire:model.live="editLocale" size="sm" class="w-40" :aria-label="__('Editing language')" data-test="edit-locale">
                    @foreach ($resume->enabled_locales as $code)
                        <flux:select.option :value="$code">{{ \App\Enums\Locale::from($code)->nativeName() }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
            <flux:modal.trigger name="resume-settings">
                <flux:button size="sm" icon="cog-6-tooth" data-test="resume-settings">{{ __('Settings') }}</flux:button>
            </flux:modal.trigger>
        </div>
    </div>

    @if ($editLocale !== $resume->default_locale)
        <flux:callout icon="language" color="blue" data-test="translation-mode">
            <flux:callout.text>
                {{ __('You are editing the :language version.', ['language' => \App\Enums\Locale::from($editLocale)->nativeName()]) }}
                {{ $resume->hidesUntranslated() ? __('Untranslated fields are hidden in this language.') : __('Empty fields show the main language text in the preview.') }}
                <flux:link :href="route('resumes.translate', ['resume' => $resume, 'lang' => $editLocale])" wire:navigate data-test="open-translations">{{ __('Translate side by side') }}</flux:link>
            </flux:callout.text>
        </flux:callout>
    @endif

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
        {{-- Editor --}}
        <div class="flex min-w-0 flex-col gap-6">
            {{-- Date personale --}}
            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700" data-test="personal-card">
                <flux:heading size="lg" class="mb-4">{{ __('Personal information') }}</flux:heading>

                <div class="mb-5 flex items-center gap-4">
                    @if ($resume->photo_path)
                        <img src="{{ route('resumes.photo', ['resume' => $resume, 'v' => substr(md5($resume->photo_path), 0, 8)]) }}" alt="{{ __('Photo') }}" class="size-20 rounded-lg object-cover" data-test="photo-preview">
                    @else
                        <div class="flex size-20 items-center justify-center rounded-lg bg-zinc-100 dark:bg-zinc-700">
                            <flux:icon.user class="size-8 text-zinc-400" />
                        </div>
                    @endif
                    <div class="flex flex-col gap-2">
                        <div class="flex flex-wrap gap-2">
                            <label class="cursor-pointer">
                                <span class="inline-flex items-center gap-2 rounded-lg border border-zinc-200 px-3 py-1.5 text-sm font-medium hover:bg-zinc-50 dark:border-zinc-600 dark:hover:bg-zinc-700">
                                    <flux:icon.photo variant="micro" />
                                    {{ $resume->photo_path ? __('Change photo') : __('Upload photo') }}
                                </span>
                                <input type="file" wire:model="photo" accept="image/jpeg,image/png,image/webp" class="sr-only" data-test="photo-input">
                            </label>
                            @if ($resume->photo_path)
                                <flux:button size="sm" variant="ghost" wire:click="removePhoto" data-test="photo-remove">{{ __('Remove') }}</flux:button>
                            @endif
                        </div>
                        <div wire:loading wire:target="photo" class="text-sm text-zinc-500">{{ __('Uploading...') }}</div>
                        <flux:text size="sm">{{ __('JPG, PNG or WebP. We resize it and remove the location and camera data.') }}</flux:text>
                        <flux:error name="photo" />
                    </div>
                </div>

                <form wire:submit="savePersonal" class="flex flex-col gap-4">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <flux:input wire:model="personal.first_name" :label="__('First name')" required data-test="personal-first-name" />
                        <flux:input wire:model="personal.last_name" :label="__('Last name')" data-test="personal-last-name" />
                        <flux:input wire:model="personal.headline" :label="__('Headline')" :placeholder="__('e.g. Senior PHP developer')" class="sm:col-span-2" data-test="personal-headline" />
                        <flux:input wire:model="personal.email" type="email" :label="__('Email')" data-test="personal-email" />
                        <flux:input wire:model="personal.phone" type="tel" :label="__('Phone')" data-test="personal-phone" />
                        <flux:input wire:model="personal.address" :label="__('Address')" class="sm:col-span-2" />
                        <flux:input wire:model="personal.city" :label="__('City')" />
                        <flux:input wire:model="personal.country" :label="__('Country')" />
                        <flux:input wire:model="personal.nationality" :label="__('Nationality')" />
                        <flux:input wire:model="personal.birth_date" type="date" :label="__('Date of birth')" />
                    </div>

                    <div class="flex flex-col gap-2">
                        <flux:label>{{ __('Links') }}</flux:label>
                        @foreach ($personal->links as $index => $link)
                            <div class="flex items-start gap-2" wire:key="link-{{ $index }}">
                                <flux:input wire:model="personal.links.{{ $index }}.label" :placeholder="__('LinkedIn, GitHub, portfolio...')" class="w-28 shrink-0 sm:w-40" :aria-label="__('Link name')" />
                                <flux:input wire:model="personal.links.{{ $index }}.url" type="url" placeholder="https://" class="min-w-0 flex-1" :aria-label="__('Link address')" />
                                <flux:button variant="ghost" icon="x-mark" wire:click="removeLink({{ $index }})" :aria-label="__('Remove')" />
                            </div>
                        @endforeach
                        @if (count($personal->links) < \App\Livewire\Forms\ResumePersonalForm::MAX_LINKS)
                            <div>
                                <flux:button size="sm" variant="ghost" icon="plus" wire:click="addLink" data-test="personal-add-link">{{ __('Add link') }}</flux:button>
                            </div>
                        @endif
                    </div>

                    <flux:text size="sm">{{ __('Email, phone, address and date of birth are stored encrypted.') }} <flux:link :href="route('resumes.privacy', $resume)" wire:navigate>{{ __('Choose what visitors see') }}</flux:link></flux:text>

                    <div>
                        <flux:button type="submit" variant="primary" data-test="personal-save">{{ __('Save') }}</flux:button>
                    </div>
                </form>
            </div>

            {{-- Secțiuni --}}
            <div class="flex flex-col gap-3">
                <div class="flex items-center justify-between gap-3">
                    <flux:heading size="lg">{{ __('Sections') }}</flux:heading>
                    @if ($this->availableSectionTypes)
                        <flux:modal.trigger name="add-section">
                            <flux:button size="sm" icon="plus" data-test="section-add">{{ __('Add section') }}</flux:button>
                        </flux:modal.trigger>
                    @endif
                </div>
                <flux:text size="sm">{{ __('Drag sections and entries by the handle to change their order.') }}</flux:text>

                <div wire:sort="sortSections" class="flex flex-col gap-3" data-test="sections-list">
                    @foreach ($resume->sections as $section)
                        <div wire:sort:item="{{ $section->id }}" wire:key="section-{{ $section->id }}" @class(['rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-800', 'opacity-60' => ! $section->is_visible]) data-test="section" data-type="{{ $section->type->value }}">
                            <div class="flex items-center gap-2 p-3">
                                <button type="button" wire:sort:handle class="cursor-grab touch-none p-1 text-zinc-400 hover:text-zinc-600" aria-label="{{ __('Drag to reorder') }}">
                                    <flux:icon.bars-3 variant="mini" />
                                </button>
                                <flux:icon :name="$section->type->icon()" variant="mini" class="text-zinc-500" />
                                <flux:heading class="min-w-0 flex-1 truncate" data-test="section-title">{{ $section->displayTitle($editLocale) }}</flux:heading>
                                @unless ($section->is_visible)
                                    <flux:badge size="sm" color="zinc">{{ __('Hidden') }}</flux:badge>
                                @endunless
                                <flux:button size="sm" variant="ghost" icon="plus" wire:click="newItem({{ $section->id }})" data-test="item-add">
                                    <span class="max-sm:hidden">{{ $section->type->isSingleItem() && $section->items->isNotEmpty() ? __('Edit') : __('Add') }}</span>
                                </flux:button>
                                <flux:dropdown align="end">
                                    <flux:button size="sm" variant="ghost" icon="ellipsis-vertical" :aria-label="__('Actions')" data-test="section-actions" />
                                    <flux:menu>
                                        <flux:menu.item icon="arrow-up" wire:click="sortSections({{ $section->id }}, {{ max(0, $loop->index - 1) }})" :disabled="$loop->first">{{ __('Move up') }}</flux:menu.item>
                                        <flux:menu.item icon="arrow-down" wire:click="sortSections({{ $section->id }}, {{ $loop->index + 1 }})" :disabled="$loop->last" data-test="section-move-down">{{ __('Move down') }}</flux:menu.item>
                                        <flux:menu.item icon="pencil" wire:click="startRename({{ $section->id }})" data-test="section-rename">{{ __('Rename') }}</flux:menu.item>
                                        <flux:menu.item :icon="$section->is_visible ? 'eye-slash' : 'eye'" wire:click="toggleSection({{ $section->id }})" data-test="section-toggle">
                                            {{ $section->is_visible ? __('Hide from CV') : __('Show in CV') }}
                                        </flux:menu.item>
                                        <flux:menu.separator />
                                        <flux:menu.item variant="danger" icon="trash" wire:click="deleteSection({{ $section->id }})" wire:confirm="{{ __('Delete this section and all its entries?') }}" data-test="section-delete">{{ __('Delete') }}</flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            </div>

                            @if ($section->items->isNotEmpty())
                                <div wire:sort="sortItems" class="flex flex-col border-t border-zinc-100 dark:border-zinc-700">
                                    @foreach ($section->items as $entry)
                                        <div wire:sort:item="{{ $entry->id }}" wire:key="item-{{ $entry->id }}" class="flex items-center gap-2 border-b border-zinc-100 px-3 py-2 last:border-b-0 dark:border-zinc-700" data-test="item">
                                            @unless ($section->type->isSingleItem())
                                                <button type="button" wire:sort:handle class="cursor-grab touch-none p-1 text-zinc-300 hover:text-zinc-500" aria-label="{{ __('Drag to reorder') }}">
                                                    <flux:icon.bars-2 variant="micro" />
                                                </button>
                                            @endunless
                                            <button type="button" class="min-w-0 flex-1 text-start" wire:click="editItem({{ $entry->id }})">
                                                <span class="block truncate text-sm font-medium" data-test="item-title">
                                                    {{ $section->type->hasField('title') ? ($entry->text('title', $editLocale) ?: __('(untitled)')) : \Illuminate\Support\Str::limit($entry->text('description', $editLocale), 80) }}
                                                </span>
                                                @if ($entry->text('subtitle', $editLocale) || $entry->period())
                                                    <span class="block truncate text-xs text-zinc-500">{{ collect([$entry->text('subtitle', $editLocale), $entry->period()])->filter()->join(' · ') }}</span>
                                                @endif
                                            </button>
                                            @if ($editLocale !== $resume->default_locale && $entry->getTranslation('title', $editLocale, false) === '' && $section->type->hasField('title'))
                                                <flux:badge size="sm" color="amber">{{ __('Not translated') }}</flux:badge>
                                            @endif
                                            <flux:button size="xs" variant="ghost" icon="pencil-square" wire:click="editItem({{ $entry->id }})" :aria-label="__('Edit')" />
                                            <flux:button size="xs" variant="ghost" icon="trash" wire:click="deleteItem({{ $entry->id }})" wire:confirm="{{ __('Delete this entry?') }}" :aria-label="__('Delete')" data-test="item-delete" />
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- Previzualizare live --}}
        <div class="min-w-0 xl:sticky xl:top-6 xl:self-start">
            @php($renderer = app(\App\Resumes\ResumeRenderer::class))
            @php($cv = $renderer->viewModel($resume, $editLocale))
            @php($templateColors = \App\Resumes\ResumeTemplates::colors($cv->template))
            <div class="mb-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" data-test="template-picker">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <flux:heading>{{ __('Template') }}</flux:heading>
                    <flux:button size="sm" variant="primary" icon="arrow-down-tray" :href="route('resumes.pdf', ['resume' => $resume, 'lang' => $editLocale])" data-test="download-pdf">
                        {{ __('Download PDF') }}
                    </flux:button>
                </div>
                <div class="grid grid-cols-3 gap-2 sm:grid-cols-5" role="radiogroup" aria-label="{{ __('Template') }}">
                    @foreach (\App\Resumes\ResumeTemplates::all() as $key => $template)
                        @php($selected = $cv->template === $key)
                        <button type="button" role="radio" aria-checked="{{ $selected ? 'true' : 'false' }}" wire:click="chooseTemplate('{{ $key }}')" title="{{ __($template['description']) }}" data-test="template-{{ $key }}"
                            @class(['min-w-0 rounded-lg border-2 p-1 text-center transition focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500', 'border-blue-600 bg-blue-50 dark:bg-blue-950' => $selected, 'border-zinc-200 hover:border-zinc-400 dark:border-zinc-700' => ! $selected])>
                            <img src="{{ asset($template['preview']) }}" alt="" class="aspect-[210/297] w-full rounded border border-zinc-100 bg-white" loading="lazy">
                            <span class="mt-1 block truncate text-xs font-medium">{{ __($template['name']) }}</span>
                        </button>
                    @endforeach
                </div>
                @if ($templateColors)
                    <div class="mt-3 flex flex-wrap items-center gap-2" data-test="template-colors">
                        <flux:text size="sm">{{ __('Accent color') }}:</flux:text>
                        @foreach ($templateColors as $color)
                            <button type="button" wire:click="chooseColor('{{ $color }}')" aria-label="{{ __('Accent color') }} {{ $color }}" aria-pressed="{{ $cv->accent === $color ? 'true' : 'false' }}" data-test="template-color"
                                style="background: {{ $color }}"
                                @class(['size-7 rounded-full border-2 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500', 'border-zinc-900 ring-2 ring-offset-1 ring-zinc-900 dark:border-white dark:ring-white' => $cv->accent === $color, 'border-white dark:border-zinc-800' => $cv->accent !== $color])></button>
                        @endforeach
                    </div>
                @endif
            </div>
            <div class="mb-2 flex items-center justify-between">
                <flux:heading>{{ __('Preview') }}</flux:heading>
                <flux:text size="sm">{{ \App\Enums\Locale::from($editLocale)->nativeName() }}</flux:text>
            </div>
            <div class="max-h-[80vh] overflow-y-auto rounded-xl border border-zinc-200 bg-white text-zinc-900 shadow-sm dark:border-zinc-700" data-test="resume-preview">
                {!! $renderer->html($cv, $resume->photo_path ? route('resumes.photo', ['resume' => $resume, 'v' => substr(md5($resume->photo_path), 0, 8)]) : null) !!}
            </div>
        </div>
    </div>

    {{-- Setări --}}
    <flux:modal name="resume-settings" class="w-full max-w-lg">
        <form wire:submit="saveSettings" class="flex flex-col gap-5">
            <flux:heading size="lg">{{ __('CV settings') }}</flux:heading>
            <flux:input wire:model="title" :label="__('CV name')" required data-test="settings-title" />
            <flux:input wire:model="slug" :label="__('Public address')" :description:trailing="__('Lowercase letters, digits and dashes.')" required data-test="settings-slug">
                <x-slot name="iconLeading"><span class="text-xs text-zinc-400">/cv/</span></x-slot>
            </flux:input>
            <flux:select wire:model="defaultLocale" :label="__('Main language')" data-test="settings-default-locale">
                @foreach (Locale::cases() as $lang)
                    <flux:select.option :value="$lang->value">{{ $lang->nativeName() }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:checkbox.group wire:model="enabledLocales" :label="__('CV languages')" :description="__('The languages in which you will translate this CV.')">
                @foreach (Locale::cases() as $lang)
                    <flux:checkbox :value="$lang->value" :label="$lang->nativeName()" data-test="settings-locale-{{ $lang->value }}" />
                @endforeach
            </flux:checkbox.group>
            <flux:select wire:model="translationFallback" :label="__('When a field is not translated')" data-test="settings-fallback">
                <flux:select.option value="default">{{ __('Show the main language text') }}</flux:select.option>
                <flux:select.option value="hide">{{ __('Hide it') }}</flux:select.option>
            </flux:select>
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" data-test="settings-save">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Adăugare secțiune --}}
    <flux:modal name="add-section" class="w-full max-w-md">
        <form wire:submit="addSection" class="flex flex-col gap-5">
            <flux:heading size="lg">{{ __('Add section') }}</flux:heading>
            <flux:select wire:model.live="newSectionType" :label="__('Section type')" :placeholder="__('Choose...')" data-test="new-section-type">
                @foreach ($this->availableSectionTypes as $type)
                    <flux:select.option :value="$type->value">{{ $type->label() }}</flux:select.option>
                @endforeach
            </flux:select>
            @if ($newSectionType === \App\Enums\ResumeSectionType::Custom->value)
                <flux:input wire:model="newSectionTitle" :label="__('Section title')" required data-test="new-section-title" />
            @endif
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" data-test="new-section-save">{{ __('Add') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Redenumire secțiune --}}
    <flux:modal name="rename-section" class="w-full max-w-md">
        <form wire:submit="renameSection" class="flex flex-col gap-5">
            <div>
                <flux:heading size="lg">{{ __('Rename section') }}</flux:heading>
                <flux:text>{{ __('Leave empty to use the standard title.') }}</flux:text>
            </div>
            <flux:input wire:model="sectionTitle" :label="__('Section title')" data-test="rename-section-title" />
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" data-test="rename-section-save">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Element (adăugare / editare) --}}
    <flux:modal name="item-form" class="w-full max-w-2xl">
        @if ($item->type !== '')
            @php($itemType = \App\Enums\ResumeSectionType::from($item->type))
            <form wire:submit="saveItem" class="flex flex-col gap-5" data-test="item-form">
                <flux:heading size="lg">{{ $itemType->label() }}</flux:heading>

                <div class="grid gap-4 sm:grid-cols-2">
                    @if ($itemType->hasField('title'))
                        <flux:input wire:model="item.title" :label="$itemType->fieldLabel('title')" required class="{{ $itemType->hasField('subtitle') ? '' : 'sm:col-span-2' }}" data-test="item-title-input" />
                    @endif
                    @if ($itemType->hasField('subtitle'))
                        <flux:input wire:model="item.subtitle" :label="$itemType->fieldLabel('subtitle')" data-test="item-subtitle-input" />
                    @endif
                    @if ($itemType->hasField('location'))
                        <flux:input wire:model="item.location" :label="__('Location')" :placeholder="__('City, country')" />
                    @endif
                    @if ($itemType->hasField('url'))
                        <flux:input wire:model="item.url" type="url" :label="__('Link')" placeholder="https://" />
                    @endif
                    @if ($itemType->hasField('level'))
                        <flux:select wire:model="item.level" :label="__('Level')">
                            <flux:select.option value="">{{ __('Not specified') }}</flux:select.option>
                            @foreach (SkillLevel::cases() as $level)
                                <flux:select.option :value="$level->value">{{ $level->label() }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    @endif
                </div>

                @if ($itemType->hasField('cefr'))
                    <flux:checkbox wire:model.live="item.native" :label="__('Mother tongue')" data-test="item-native" />
                    @unless ($item->native)
                        <div class="grid gap-3 sm:grid-cols-5">
                            @foreach (LanguageLevel::skills() as $skill => $label)
                                <flux:select wire:model="item.cefr.{{ $skill }}" :label="$label" size="sm" data-test="item-cefr-{{ $skill }}">
                                    <flux:select.option value="">–</flux:select.option>
                                    @foreach (LanguageLevel::cases() as $level)
                                        <flux:select.option :value="$level->value">{{ $level->value }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                            @endforeach
                        </div>
                        <flux:text size="sm">{{ __('Levels from the Common European Framework of Reference: A1/A2 basic, B1/B2 independent, C1/C2 proficient.') }}</flux:text>
                    @endunless
                @endif

                @if ($itemType->hasField('dates'))
                    <div class="grid gap-4 sm:grid-cols-2">
                        <flux:input wire:model="item.start_date" type="month" :label="__('From')" data-test="item-start" />
                        @unless ($item->is_current)
                            <flux:input wire:model="item.end_date" type="month" :label="__('To')" data-test="item-end" />
                        @endunless
                    </div>
                    <flux:checkbox wire:model.live="item.is_current" :label="__('Ongoing')" data-test="item-current" />
                @endif

                @if ($itemType->hasField('description'))
                    <flux:textarea wire:model="item.description" :label="$itemType->fieldLabel('description')" rows="5" data-test="item-description" />
                @endif

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary" data-test="item-save">{{ __('Save') }}</flux:button>
                </div>
            </form>
        @endif
    </flux:modal>
</div>
