<?php

use App\Enums\DrivingLicenceCategory;
use App\Enums\LanguageLevel;
use App\Enums\Relocation;
use App\Enums\Locale;
use App\Enums\ResumeSectionType;
use App\Enums\SkillLevel;
use App\Enums\SocialNetwork;
use App\Enums\WorkMode;
use App\Livewire\Forms\ResumeItemForm;
use App\Livewire\Forms\ResumePersonalForm;
use App\Models\Resume;
use App\Models\ResumeItem;
use App\Models\ResumePersonal;
use App\Models\ResumeSection;
use App\Resumes\ItemGroups;
use App\Resumes\ResumeTemplates;
use App\Support\ResumePhotoProcessor;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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

    /** Elementul de la care se adaugă o poziție nouă la aceeași organizație. */
    #[Locked]
    public ?int $groupSourceId = null;

    /** Organizația editată (toate pozițiile grupului). */
    #[Locked]
    public ?int $groupItemId = null;

    public string $groupName = '';

    public string $groupLocation = '';

    /** @var array<int|string, string> Competențe scrise rapid, separate prin virgulă, per secțiune. */
    public array $quickAdd = [];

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

    public function addLink(string $network = ''): void
    {
        $this->personal->addLink($network);
    }

    public function removeLink(int $index): void
    {
        $this->personal->removeLink($index);
    }

    public function addNationality(): void
    {
        $this->personal->addNationality();
    }

    public function removeNationality(int $index): void
    {
        $this->personal->removeNationality($index);
    }

    public function savePersonal(): void
    {
        try {
            $this->personal->saveTo($this->personalModel($this->resume), $this->editLocale);
        } catch (ValidationException $e) {
            // Eroarea poate fi într-o filă ascunsă: o deschidem pe cea cu prima greșeală.
            $field = (string) array_key_first($e->errors());
            $this->dispatch('personal-tab', tab: match (true) {
                str_starts_with($field, 'personal.links') => 'social',
                (bool) preg_match('/^personal\.(nationalities|birth_date|work_modes|relocation)/', $field) => 'about',
                default => 'contact',
            });

            throw $e;
        }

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

        if ($section->type->hasSingleForm() && $section->items->isNotEmpty()) {
            $this->editItem($section->items->first()->id);

            return;
        }

        $this->groupSourceId = null;
        $this->item->start($section, null, $this->editLocale);
        Flux::modal('item-form')->show();
    }

    /**
     * O poziție nouă la aceeași organizație: angajatorul / instituția și localitatea sunt deja completate.
     */
    public function addPosition(int $itemId): void
    {
        $source = $this->findItem($itemId);
        abort_unless($source->section->type->groupsBySubtitle(), 404);

        $this->item->start($source->section, null, $this->editLocale);
        $this->item->subtitle = $source->text('subtitle', $this->editLocale);
        $this->item->location = $source->text('location', $this->editLocale);
        $this->groupSourceId = $source->id;

        Flux::modal('item-form')->show();
    }

    /**
     * La alegerea unei organizații existente din listă, localitatea se completează singură.
     */
    public function updatedItemSubtitle(string $value): void
    {
        if ($this->item->location !== '' || ! $this->item->sectionId) {
            return;
        }

        $match = $this->findSection($this->item->sectionId)->items
            ->first(fn (ResumeItem $entry) => mb_strtolower($entry->text('subtitle', $this->editLocale)) === mb_strtolower(trim($value)));

        if ($match) {
            $this->item->location = $match->text('location', $this->editLocale);
        }
    }

    public function editItem(int $itemId): void
    {
        $item = $this->findItem($itemId);
        $this->groupSourceId = null;
        $this->item->start($item->section, $item, $this->editLocale);

        Flux::modal('item-form')->show();
    }

    public function saveItem(): void
    {
        $section = $this->findSection((int) $this->item->sectionId);
        $source = $this->groupSourceId ? $this->findItem($this->groupSourceId) : null;

        if ($this->item->itemId) {
            $model = $this->findItem($this->item->itemId);
        } else {
            $model = new ResumeItem;
            $model->section_id = $section->id;
            $model->position = (int) $section->items()->max('position') + 1;
        }

        $model->setRelation('section', $section);
        $this->item->saveTo($model, $this->editLocale);

        if ($source && $source->section_id === $section->id
            && mb_strtolower(trim($this->item->subtitle)) === mb_strtolower($source->text('subtitle', $this->editLocale))) {
            // Aceeași organizație și în celelalte limbi, iar poziția nouă intră prima în grupul ei.
            foreach ($this->resume->locales() as $code) {
                if ($code !== $this->editLocale) {
                    foreach (['subtitle', 'location'] as $field) {
                        $model->setTranslation($field, $code, (string) $source->getTranslation($field, $code, false));
                    }
                }
            }
            $model->save();

            $group = $this->groupOf($source);
            $ids = $section->items()->pluck('id')->all();
            $this->reorder($ids, $model->id, (int) array_search($group->first()->id, array_values(array_diff($ids, [$model->id])), true), ResumeItem::class);
        }

        $this->groupSourceId = null;
        $this->touchResume();
        $this->refreshResume();

        Flux::modal('item-form')->close();
        Flux::toast(variant: 'success', text: __('Saved.'));
    }

    /**
     * Competențele scrise rapid („PHP, Laravel, Docker”) devin elemente; cele existente nu se dublează.
     */
    public function quickAddItems(int $sectionId): void
    {
        $section = $this->findSection($sectionId);
        abort_unless($section->type->supportsQuickAdd(), 404);

        $names = collect(preg_split('/[,;\n]+/u', (string) ($this->quickAdd[$sectionId] ?? '')) ?: [])
            ->map(fn (string $name) => trim(preg_replace('/\s+/u', ' ', $name) ?? ''))
            ->filter(fn (string $name) => $name !== '' && mb_strlen($name) <= 150)
            ->unique(fn (string $name) => mb_strtolower($name));

        $existing = $section->items->map(fn (ResumeItem $entry) => mb_strtolower($entry->text('title', $this->editLocale)))->all();
        $position = (int) $section->items()->max('position');
        $added = 0;

        foreach ($names as $name) {
            if (in_array(mb_strtolower($name), $existing, true) || $section->items()->count() >= 100) {
                continue;
            }

            $entry = new ResumeItem;
            $entry->section_id = $section->id;
            $entry->position = ++$position;
            $entry->setTranslation('title', $this->editLocale, $name);
            $entry->save();
            $existing[] = mb_strtolower($name);
            $added++;
        }

        $this->quickAdd[$sectionId] = '';
        $this->touchResume();
        $this->refreshResume();

        Flux::toast(variant: $added ? 'success' : 'warning', text: $added
            ? trans_choice(':count skill added.|:count skills added.', $added)
            : __('These skills are already in the list.'));
    }

    // ---- Organizații (grupuri de poziții) ----

    public function editGroup(int $itemId): void
    {
        $item = $this->findItem($itemId);
        abort_unless($item->section->type->groupsBySubtitle(), 404);

        $this->groupItemId = $item->id;
        $this->groupName = $item->text('subtitle', $this->editLocale);
        $this->groupLocation = $item->text('location', $this->editLocale);
        $this->resetValidation();

        Flux::modal('edit-group')->show();
    }

    public function saveGroup(): void
    {
        $item = $this->findItem((int) $this->groupItemId);

        $this->validate([
            'groupName' => ['required', 'string', 'max:150'],
            'groupLocation' => ['nullable', 'string', 'max:150'],
        ], [], ['groupName' => $item->section->type->fieldLabel('subtitle'), 'groupLocation' => __('location')]);

        foreach ($this->groupOf($item) as $entry) {
            $entry->setTranslation('subtitle', $this->editLocale, trim($this->groupName));
            $entry->setTranslation('location', $this->editLocale, trim($this->groupLocation));
            $entry->save();
        }

        $this->reset('groupItemId', 'groupName', 'groupLocation');
        $this->touchResume();
        $this->refreshResume();

        Flux::modal('edit-group')->close();
        Flux::toast(variant: 'success', text: __('Saved.'));
    }

    /**
     * Mută un grup întreg (toate pozițiile de la aceeași organizație). Apelat de wire:sort.
     */
    public function sortGroups(int $itemId, int $position): void
    {
        $item = $this->findItem($itemId);
        $groups = ItemGroups::for($item->section, $this->resume->default_locale);
        $moved = $groups->first(fn (Collection $group) => $group->contains('id', $item->id));
        $rest = $groups->reject(fn (Collection $group) => $group->contains('id', $item->id))->values()->all();
        array_splice($rest, max(0, min($position, count($rest))), 0, [$moved]);

        $this->savePositions(collect($rest)->flatten(1)->pluck('id')->all());
    }

    /**
     * Mută o poziție în interiorul grupului ei. $position e relativ la grup.
     */
    public function sortGroupItems(int $itemId, int $position): void
    {
        $item = $this->findItem($itemId);
        $group = $this->groupOf($item);
        $ids = $item->section->items->pluck('id')->all();
        $start = (int) array_search($group->first()->id, $ids, true);

        $this->reorder($ids, $item->id, $start + max(0, min($position, $group->count() - 1)), ResumeItem::class);
        $this->refreshResume();
    }

    /**
     * @return Collection<int, ResumeItem>
     */
    private function groupOf(ResumeItem $item): Collection
    {
        return ItemGroups::of($item, $this->resume->default_locale);
    }

    /**
     * @param  list<int>  $ids
     */
    private function savePositions(array $ids): void
    {
        DB::transaction(function () use ($ids): void {
            foreach ($ids as $index => $id) {
                ResumeItem::whereKey($id)->update(['position' => $index]);
            }
        });

        $this->touchResume();
        $this->refreshResume();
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

                <form wire:submit="savePersonal" novalidate class="flex flex-col gap-4" x-data="{ tab: 'contact' }" x-on:personal-tab.window="tab = $event.detail.tab">
                    {{-- File: date de contact, despre mine, social media (un singur buton de salvare). --}}
                    <div class="flex gap-1 overflow-x-auto border-b border-zinc-200 dark:border-zinc-700" role="tablist">
                        @foreach (['contact' => __('Contact details'), 'about' => __('About me'), 'social' => __('Social media')] as $tabKey => $tabLabel)
                            <button type="button" role="tab" x-on:click="tab = '{{ $tabKey }}'" :aria-selected="tab === '{{ $tabKey }}'" data-test="personal-tab-{{ $tabKey }}"
                                :class="tab === '{{ $tabKey }}' ? 'border-zinc-800 text-zinc-900 dark:border-white dark:text-white' : 'border-transparent text-zinc-500 hover:text-zinc-700 dark:hover:text-zinc-300'"
                                class="-mb-px shrink-0 whitespace-nowrap border-b-2 px-3 py-2 text-sm font-medium">
                                {{ $tabLabel }}
                                @if ($tabKey === 'social' && count($personal->links))
                                    <span class="ms-1 text-xs text-zinc-400">{{ count($personal->links) }}</span>
                                @endif
                            </button>
                        @endforeach
                    </div>

                    <div x-show="tab === 'contact'" class="grid gap-4 sm:grid-cols-2" role="tabpanel">
                        <flux:input wire:model="personal.first_name" :label="__('First name')" required data-test="personal-first-name" />
                        <flux:input wire:model="personal.last_name" :label="__('Last name')" data-test="personal-last-name" />
                        <flux:input wire:model="personal.headline" :label="__('Headline')" :placeholder="__('e.g. Senior PHP developer')" class="sm:col-span-2" data-test="personal-headline" />
                        <flux:input wire:model="personal.email" type="email" :label="__('Email')" data-test="personal-email" />
                        <flux:input wire:model="personal.phone" type="tel" :label="__('Phone')" data-test="personal-phone" />
                        <flux:input wire:model="personal.address" :label="__('Address')" class="sm:col-span-2" />
                        <flux:input wire:model="personal.city" :label="__('City')" />
                        <flux:input wire:model="personal.country" :label="__('Country')" />
                    </div>

                    <div x-show="tab === 'about'" x-cloak class="flex flex-col gap-5" role="tabpanel" data-test="personal-about">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="flex flex-col gap-2">
                                <flux:label>{{ __('Nationality') }}</flux:label>
                                @foreach ($personal->nationalities as $index => $value)
                                    <div class="flex items-start gap-2" wire:key="nationality-{{ $index }}">
                                        <flux:input wire:model="personal.nationalities.{{ $index }}" class="min-w-0 flex-1" :aria-label="__('Nationality')" :placeholder="__('e.g. Moldovan')" data-test="personal-nationality" />
                                        @if (count($personal->nationalities) > 1)
                                            <flux:button variant="ghost" icon="x-mark" wire:click="removeNationality({{ $index }})" :aria-label="__('Remove')" />
                                        @endif
                                    </div>
                                    <flux:error name="personal.nationalities.{{ $index }}" />
                                @endforeach
                                @if (count($personal->nationalities) < \App\Livewire\Forms\ResumePersonalForm::MAX_NATIONALITIES)
                                    <div>
                                        <flux:button size="sm" variant="ghost" icon="plus" wire:click="addNationality" data-test="personal-add-nationality">{{ __('Add another nationality') }}</flux:button>
                                    </div>
                                @endif
                            </div>
                            <flux:input wire:model="personal.birth_date" type="date" :label="__('Date of birth')" />
                        </div>

                        <flux:checkbox.group wire:model="personal.work_modes" :label="__('Preferred work mode')" :description="__('Choose all that suit you.')" data-test="personal-work-modes">
                            <div class="flex flex-wrap gap-x-6 gap-y-2">
                                @foreach (WorkMode::cases() as $mode)
                                    <flux:checkbox :value="$mode->value" :label="$mode->label()" data-test="work-mode-{{ $mode->value }}" />
                                @endforeach
                            </div>
                        </flux:checkbox.group>

                        <flux:radio.group wire:model="personal.relocation" :label="__('Ready to relocate?')" data-test="personal-relocation">
                            <flux:radio value="" :label="__('Not specified')" />
                            @foreach (Relocation::cases() as $option)
                                <flux:radio :value="$option->value" :label="$option->label()" data-test="relocation-{{ $option->value }}" />
                            @endforeach
                        </flux:radio.group>
                    </div>

                    <div x-show="tab === 'social'" x-cloak class="flex flex-col gap-3" role="tabpanel" data-test="personal-social">
                        <flux:text size="sm">{{ __('Add your profiles. For known networks you can type just the username.') }}</flux:text>
                        @foreach ($personal->links as $index => $link)
                            <div class="flex flex-col gap-2 rounded-lg border border-zinc-100 p-2 sm:flex-row sm:items-start sm:border-0 sm:p-0 dark:border-zinc-700" wire:key="link-{{ $index }}" data-test="social-link">
                                <flux:select wire:model.live="personal.links.{{ $index }}.network" class="sm:w-44 sm:shrink-0" :aria-label="__('Network')" data-test="social-network">
                                    @foreach (SocialNetwork::cases() as $network)
                                        <flux:select.option :value="$network->value">{{ $network->label() }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                                @php($base = SocialNetwork::tryFrom($link['network'])?->profileBase())
                                <flux:input wire:model="personal.links.{{ $index }}.url" class="min-w-0 flex-1" :aria-label="__('Link address')" :placeholder="$base ? $base.__('username') : 'https://'" data-test="social-url" />
                                @if (in_array($link['network'], ['website', 'other'], true))
                                    <flux:input wire:model="personal.links.{{ $index }}.label" class="sm:w-36 sm:shrink-0" :placeholder="__('Name (optional)')" :aria-label="__('Link name')" />
                                @endif
                                <flux:button variant="ghost" icon="x-mark" wire:click="removeLink({{ $index }})" :aria-label="__('Remove')" class="self-end sm:self-auto" />
                            </div>
                            <flux:error name="personal.links.{{ $index }}.url" />
                        @endforeach
                        @if (count($personal->links) < \App\Livewire\Forms\ResumePersonalForm::MAX_LINKS)
                            <div class="flex flex-wrap gap-2">
                                @foreach ([SocialNetwork::LinkedIn, SocialNetwork::GitHub, SocialNetwork::Facebook, SocialNetwork::Telegram, SocialNetwork::Website] as $quick)
                                    <flux:button size="sm" variant="ghost" icon="plus" wire:click="addLink('{{ $quick->value }}')" data-test="personal-add-link-{{ $quick->value }}">{{ $quick->label() }}</flux:button>
                                @endforeach
                                <flux:button size="sm" variant="ghost" icon="plus" wire:click="addLink('other')" data-test="personal-add-link">{{ __('Other network') }}</flux:button>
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
                                    <span class="max-sm:hidden">{{ $section->type->hasSingleForm() && $section->items->isNotEmpty() ? __('Edit') : __('Add') }}</span>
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

                            @if ($section->type->groupsBySubtitle() && $section->items->isNotEmpty())
                                {{-- Pozițiile de la aceeași organizație stau împreună; grupul se mută întreg. --}}
                                <div wire:sort="sortGroups" class="flex flex-col border-t border-zinc-100 dark:border-zinc-700" data-test="groups">
                                    @foreach (\App\Resumes\ItemGroups::for($section, $resume->default_locale) as $group)
                                        @php($first = $group->first())
                                        <div wire:sort:item="{{ $first->id }}" wire:key="group-{{ $first->id }}" class="border-b border-zinc-100 last:border-b-0 dark:border-zinc-700" data-test="group">
                                            @if ($group->count() > 1)
                                                <div class="flex items-center gap-2 bg-zinc-50 px-3 py-2 dark:bg-zinc-900/40">
                                                    <button type="button" wire:sort:handle class="cursor-grab touch-none p-1 text-zinc-300 hover:text-zinc-500" aria-label="{{ __('Drag to reorder') }}">
                                                        <flux:icon.bars-2 variant="micro" />
                                                    </button>
                                                    <flux:icon :name="$section->type === \App\Enums\ResumeSectionType::Education ? 'building-library' : 'building-office'" variant="micro" class="text-zinc-400" />
                                                    <span class="min-w-0 flex-1 truncate text-sm font-semibold" data-test="group-name">{{ $first->text('subtitle', $editLocale) }}@if ($first->text('location', $editLocale))<span class="font-normal text-zinc-500"> · {{ $first->text('location', $editLocale) }}</span>@endif</span>
                                                    <flux:button size="xs" variant="ghost" icon="plus" wire:click="addPosition({{ $first->id }})" data-test="group-add-position">
                                                        <span class="max-sm:hidden">{{ $section->type === \App\Enums\ResumeSectionType::Education ? __('Add studies') : __('Add position') }}</span>
                                                    </flux:button>
                                                    <flux:button size="xs" variant="ghost" icon="pencil" wire:click="editGroup({{ $first->id }})" :aria-label="__('Edit organization')" data-test="group-edit" />
                                                </div>
                                            @endif
                                            <div @if ($group->count() > 1) wire:sort="sortGroupItems" @endif class="flex flex-col">
                                                @foreach ($group as $entry)
                                                    <div @if ($group->count() > 1) wire:sort:item="{{ $entry->id }}" @endif wire:key="item-{{ $entry->id }}" @class(['flex items-center gap-2 px-3 py-2', 'ps-8' => $group->count() > 1]) data-test="item">
                                                        <button type="button" wire:sort:handle class="cursor-grab touch-none p-1 text-zinc-300 hover:text-zinc-500" aria-label="{{ __('Drag to reorder') }}">
                                                            <flux:icon.bars-2 variant="micro" />
                                                        </button>
                                                        <button type="button" class="min-w-0 flex-1 text-start" wire:click="editItem({{ $entry->id }})">
                                                            <span class="block truncate text-sm font-medium" data-test="item-title">{{ $entry->text('title', $editLocale) ?: __('(untitled)') }}</span>
                                                            @php($meta = $group->count() > 1 ? [$entry->period()] : [$entry->text('subtitle', $editLocale), $entry->period()])
                                                            @if (array_filter($meta))
                                                                <span class="block truncate text-xs text-zinc-500">{{ collect($meta)->filter()->join(' · ') }}</span>
                                                            @endif
                                                        </button>
                                                        @if ($editLocale !== $resume->default_locale && $entry->getTranslation('title', $editLocale, false) === '')
                                                            <flux:badge size="sm" color="amber">{{ __('Not translated') }}</flux:badge>
                                                        @endif
                                                        @if ($group->count() === 1 && $entry->text('subtitle', $editLocale) !== '')
                                                            <flux:button size="xs" variant="ghost" icon="plus" wire:click="addPosition({{ $entry->id }})" :aria-label="$section->type === \App\Enums\ResumeSectionType::Education ? __('Add studies') : __('Add position')" :tooltip="$section->type === \App\Enums\ResumeSectionType::Education ? __('Add studies at the same institution') : __('Add another position at this employer')" data-test="item-add-position" />
                                                        @endif
                                                        <flux:button size="xs" variant="ghost" icon="pencil-square" wire:click="editItem({{ $entry->id }})" :aria-label="__('Edit')" />
                                                        <flux:button size="xs" variant="ghost" icon="trash" wire:click="deleteItem({{ $entry->id }})" wire:confirm="{{ __('Delete this entry?') }}" :aria-label="__('Delete')" data-test="item-delete" />
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @elseif ($section->items->isNotEmpty())
                                <div wire:sort="sortItems" class="flex flex-col border-t border-zinc-100 dark:border-zinc-700">
                                    @foreach ($section->items as $entry)
                                        <div wire:sort:item="{{ $entry->id }}" wire:key="item-{{ $entry->id }}" class="flex items-center gap-2 border-b border-zinc-100 px-3 py-2 last:border-b-0 dark:border-zinc-700" data-test="item">
                                            @unless ($section->type->hasSingleForm())
                                                <button type="button" wire:sort:handle class="cursor-grab touch-none p-1 text-zinc-300 hover:text-zinc-500" aria-label="{{ __('Drag to reorder') }}">
                                                    <flux:icon.bars-2 variant="micro" />
                                                </button>
                                            @endunless
                                            <button type="button" class="min-w-0 flex-1 text-start" wire:click="editItem({{ $entry->id }})">
                                                <span class="block truncate text-sm font-medium" data-test="item-title">
                                                    @if ($section->type->hasField('categories'))
                                                        {{ implode(', ', \App\Enums\DrivingLicenceCategory::sort((array) ($entry->metaValue('categories') ?? \App\Enums\DrivingLicenceCategory::parse($entry->text('title', $editLocale))))) ?: __('(untitled)') }}
                                                    @elseif ($section->type->hasField('title'))
                                                        {{ $entry->text('title', $editLocale) ?: __('(untitled)') }}
                                                    @else
                                                        {{ \Illuminate\Support\Str::limit(\App\Support\RichText::plain($entry->text('description', $editLocale)), 80) }}
                                                    @endif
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

                            @if ($section->type->supportsQuickAdd())
                                <form wire:submit="quickAddItems({{ $section->id }})" class="flex items-start gap-2 border-t border-zinc-100 p-3 dark:border-zinc-700" data-test="quick-add">
                                    <flux:input wire:model="quickAdd.{{ $section->id }}" size="sm" class="min-w-0 flex-1" :placeholder="__('Add several at once: PHP, Laravel, Docker')" :aria-label="__('Add several skills at once')" data-test="quick-add-input" />
                                    <flux:button type="submit" size="sm" icon="plus" data-test="quick-add-save">{{ __('Add') }}</flux:button>
                                </form>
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

    {{-- Organizație (toate pozițiile din grup) --}}
    <flux:modal name="edit-group" class="w-full max-w-md">
        <form wire:submit="saveGroup" class="flex flex-col gap-5">
            <div>
                <flux:heading size="lg">{{ __('Edit organization') }}</flux:heading>
                <flux:text>{{ __('The change applies to all positions at this organization.') }}</flux:text>
            </div>
            <flux:input wire:model="groupName" :label="__('Name')" required data-test="group-name-input" />
            <flux:input wire:model="groupLocation" :label="__('Location')" :placeholder="__('City, country')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" data-test="group-save">{{ __('Save') }}</flux:button>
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
                        @if ($itemType->groupsBySubtitle())
                            {{-- Organizațiile deja folosite apar ca sugestii: aceeași organizație = aceeași grupă în CV. --}}
                            @php($organizations = $this->resume->sections->firstWhere('id', $item->sectionId)?->items->map(fn ($entry) => $entry->text('subtitle', $editLocale))->filter()->unique()->values() ?? collect())
                            <flux:input wire:model.blur="item.subtitle" :label="$itemType->fieldLabel('subtitle')" list="organizations-{{ $item->sectionId }}" autocomplete="off" data-test="item-subtitle-input" />
                            <datalist id="organizations-{{ $item->sectionId }}">
                                @foreach ($organizations as $organization)
                                    <option value="{{ $organization }}"></option>
                                @endforeach
                            </datalist>
                        @else
                            <flux:input wire:model="item.subtitle" :label="$itemType->fieldLabel('subtitle')" data-test="item-subtitle-input" />
                        @endif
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

                @if ($itemType->hasField('categories'))
                    <flux:checkbox.group wire:model="item.categories" :label="__('Driving licence categories')" data-test="item-categories">
                        <div class="grid grid-cols-4 gap-2 sm:grid-cols-8">
                            @foreach (DrivingLicenceCategory::cases() as $category)
                                <flux:checkbox :value="$category->value" :label="$category->value" data-test="category-{{ $category->value }}" />
                            @endforeach
                        </div>
                    </flux:checkbox.group>
                @endif

                @if ($itemType->hasField('description'))
                    <x-rich-text wire:model="item.description" :label="$itemType->fieldLabel('description')" wire:key="rich-{{ $item->sectionId }}-{{ $item->itemId ?? 'new' }}-{{ $editLocale }}" data-test="item-description" />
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
