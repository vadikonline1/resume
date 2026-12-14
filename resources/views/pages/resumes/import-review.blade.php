<?php

use App\Actions\Resumes\ApplyResumeImport;
use App\Enums\LanguageLevel;
use App\Enums\ResumeImportStatus;
use App\Enums\ResumeSectionType;
use App\Enums\SkillLevel;
use App\Imports\ImportDraft;
use App\Models\Resume;
use App\Models\ResumeImport;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Review import')] class extends Component {
    #[Locked]
    public int $importId;

    /** @var array<string, mixed> */
    public array $draft = [];

    /** @var array<int, bool> secțiunile acceptate, după index */
    public array $accepted = [];

    public bool $includePersonal = true;

    public string $target = 'new';

    public string $title = '';

    public ?int $resumeId = null;

    public function mount(ResumeImport $import): void
    {
        $this->authorize('view', $import);

        $this->importId = $import->id;
        $this->title = __('Imported CV');
        $this->fillDraft($import);
    }

    #[Computed]
    public function import(): ResumeImport
    {
        $import = ResumeImport::findOrFail($this->importId);
        $this->authorize('view', $import);

        return $import;
    }

    /**
     * @return Collection<int, Resume>
     */
    #[Computed]
    public function resumes(): Collection
    {
        return Auth::user()->resumes()->latest('updated_at')->get(['id', 'title']);
    }

    #[Computed]
    public function canCreate(): bool
    {
        return Auth::user()->can('create', Resume::class);
    }

    /**
     * Apelată de wire:poll cât timp importul se procesează.
     */
    public function refreshStatus(): void
    {
        unset($this->import);
        $this->fillDraft($this->import);
    }

    private function fillDraft(ResumeImport $import): void
    {
        if ($import->status !== ResumeImportStatus::Review || $this->draft !== []) {
            return;
        }

        $this->draft = ImportDraft::normalize($import->draft ?? []);
        $this->accepted = array_fill(0, count($this->draft['sections']), true);

        if (! $this->canCreate && $this->resumes->isNotEmpty()) {
            $this->target = 'existing';
        }
        $this->resumeId = $this->resumes->first()?->id;
    }

    public function removeItem(int $section, int $item): void
    {
        $this->authorize('update', $this->import);

        if (! isset($this->draft['sections'][$section]['items'][$item])) {
            return;
        }

        unset($this->draft['sections'][$section]['items'][$item]);
        $this->draft['sections'][$section]['items'] = array_values($this->draft['sections'][$section]['items']);

        if ($this->draft['sections'][$section]['items'] === []) {
            $this->accepted[$section] = false;
        }
    }

    public function apply(ApplyResumeImport $action): void
    {
        $import = $this->import;
        $this->authorize('update', $import);
        abort_unless($import->status === ResumeImportStatus::Review, 409);

        $this->validate([
            'target' => ['required', Rule::in(['new', 'existing'])],
            'title' => [Rule::requiredIf($this->target === 'new'), 'nullable', 'string', 'max:120'],
            'resumeId' => [Rule::requiredIf($this->target === 'existing'), 'nullable', 'integer'],
        ], [], ['title' => __('CV name'), 'resumeId' => __('CV')]);

        $sections = array_keys(array_filter($this->accepted));
        if ($sections === [] && ! $this->includePersonal) {
            $this->addError('accepted', __('Accept at least one section.'));

            return;
        }

        $target = null;
        if ($this->target === 'existing') {
            $target = Auth::user()->resumes()->with('personal')->find($this->resumeId);
            if ($target === null) {
                $this->addError('resumeId', __('Choose one of your CVs.'));

                return;
            }
            $this->authorize('update', $target);
        } else {
            $this->authorize('create', Resume::class);
        }

        $resume = $action->handle($import, Auth::user(), $this->draft, $sections, $this->includePersonal, $target, trim($this->title));

        Flux::toast(variant: 'success', text: __('CV imported. Check it and complete what is missing.'));
        $this->redirectRoute('resumes.edit', $resume, navigate: true);
    }

    public function discard(): void
    {
        $this->authorize('delete', $this->import);
        $this->import->delete();

        Flux::toast(text: __('Import deleted.'));
        $this->redirectRoute('resumes.import', navigate: true);
    }
}; ?>

@php($import = $this->import)
<section class="flex w-full flex-col gap-6" @if ($import->status->isPending()) wire:poll.2s="refreshStatus" @endif>
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <flux:breadcrumbs class="mb-1">
                <flux:breadcrumbs.item :href="route('resumes.index')" wire:navigate>{{ __('My CVs') }}</flux:breadcrumbs.item>
                <flux:breadcrumbs.item :href="route('resumes.import')" wire:navigate>{{ __('Import') }}</flux:breadcrumbs.item>
                <flux:breadcrumbs.item>{{ __('Review') }}</flux:breadcrumbs.item>
            </flux:breadcrumbs>
            <flux:heading size="xl" level="1">{{ __('Review import') }}</flux:heading>
            <flux:text class="truncate">{{ $import->original_name }} · {{ $import->source->label() }}</flux:text>
        </div>
        @if ($import->status !== ResumeImportStatus::Done)
            <flux:button size="sm" variant="ghost" icon="trash" wire:click="discard" wire:confirm="{{ __('Delete this import?') }}" data-test="import-discard">{{ __('Delete import') }}</flux:button>
        @endif
    </div>

    @if ($import->status->isPending())
        <div class="flex items-center gap-3 rounded-xl border border-zinc-200 p-6 dark:border-zinc-700" data-test="import-processing">
            <flux:icon.arrow-path class="size-6 animate-spin text-zinc-400" />
            <div>
                <flux:heading>{{ __('Reading your file...') }}</flux:heading>
                <flux:text>{{ __('This usually takes a few seconds. The page updates by itself.') }}</flux:text>
            </div>
        </div>
    @elseif ($import->status === ResumeImportStatus::Failed)
        <flux:callout variant="danger" icon="exclamation-triangle" data-test="import-failed">
            <flux:callout.heading>{{ __('The import did not work') }}</flux:callout.heading>
            <flux:callout.text>{{ $import->error }}</flux:callout.text>
            <x-slot name="actions">
                <flux:button size="sm" :href="route('resumes.import')" wire:navigate>{{ __('Try another file') }}</flux:button>
                <flux:button size="sm" variant="ghost" :href="route('resumes.index')" wire:navigate>{{ __('Create the CV manually') }}</flux:button>
            </x-slot>
        </flux:callout>
    @elseif ($import->status === ResumeImportStatus::Done)
        <flux:callout variant="success" icon="check-circle" data-test="import-done">
            <flux:callout.text>{{ __('This import was already saved.') }}</flux:callout.text>
            @if ($import->resume_id)
                <x-slot name="actions">
                    <flux:button size="sm" :href="route('resumes.edit', $import->resume_id)" wire:navigate>{{ __('Open the CV') }}</flux:button>
                </x-slot>
            @endif
        </flux:callout>
    @elseif ($draft !== [])
        @foreach ($import->warnings ?? [] as $warning)
            <flux:callout icon="information-circle" color="amber" data-test="import-warning">
                <flux:callout.text>{{ $warning }}</flux:callout.text>
            </flux:callout>
        @endforeach

        <flux:text>
            {{ __('Check each section: edit what is wrong, untick what you do not want. Nothing is saved until you press “Save to CV”.') }}
            <span class="whitespace-nowrap">{{ __('Detected language') }}: <strong data-test="import-locale">{{ \App\Enums\Locale::from($draft['locale'])->nativeName() }}</strong></span>
            · {{ __('Recognised by') }}: <span data-test="import-extractor">{{ $import->extractor === 'ai' ? __('AI') : __('built-in parser') }}</span>
        </flux:text>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
            {{-- Textul extras --}}
            <div class="min-w-0 lg:sticky lg:top-6 lg:self-start">
                <details class="group rounded-xl border border-zinc-200 dark:border-zinc-700 lg:open:block" open data-test="import-text">
                    <summary class="cursor-pointer p-4 font-medium">{{ __('Extracted text') }}</summary>
                    <pre class="max-h-[70vh] overflow-auto whitespace-pre-wrap break-words border-t border-zinc-100 p-4 font-mono text-xs text-zinc-600 dark:border-zinc-700 dark:text-zinc-300">{{ $import->extracted_text }}</pre>
                </details>
            </div>

            {{-- Secțiunile propuse --}}
            <form wire:submit="apply" class="flex min-w-0 flex-col gap-4" data-test="import-review-form">
                <div class="rounded-xl border border-zinc-200 dark:border-zinc-700" data-test="import-personal">
                    <div class="flex items-center gap-3 p-4">
                        <flux:checkbox wire:model.live="includePersonal" data-test="import-personal-accept" :aria-label="__('Import personal information')" />
                        <flux:icon.user variant="mini" class="text-zinc-500" />
                        <flux:heading class="flex-1">{{ __('Personal information') }}</flux:heading>
                    </div>
                    @if ($includePersonal)
                        <div class="grid grid-cols-1 gap-3 border-t border-zinc-100 p-4 sm:grid-cols-2 dark:border-zinc-700">
                            <flux:input size="sm" wire:model="draft.personal.first_name" :label="__('First name')" data-test="import-first-name" />
                            <flux:input size="sm" wire:model="draft.personal.last_name" :label="__('Last name')" />
                            <flux:input size="sm" wire:model="draft.personal.headline" :label="__('Headline')" class="sm:col-span-2" />
                            <flux:input size="sm" wire:model="draft.personal.email" type="email" :label="__('Email')" />
                            <flux:input size="sm" wire:model="draft.personal.phone" :label="__('Phone')" />
                            <flux:input size="sm" wire:model="draft.personal.city" :label="__('City')" />
                            <flux:input size="sm" wire:model="draft.personal.country" :label="__('Country')" />
                            @foreach ($draft['personal']['links'] as $index => $link)
                                <flux:input size="sm" wire:model="draft.personal.links.{{ $index }}.url" type="url" :label="$link['label'] ?: __('Link')" class="sm:col-span-2" wire:key="link-{{ $index }}" />
                            @endforeach
                        </div>
                        <flux:text size="sm" class="px-4 pb-4">{{ __('In an existing CV only the empty personal fields are filled in.') }}</flux:text>
                    @endif
                </div>

                @forelse ($draft['sections'] as $s => $section)
                    @php($type = ResumeSectionType::tryFrom((string) ($section['type'] ?? '')))
                    @continue($type === null)
                    <div wire:key="section-{{ $s }}" @class(['rounded-xl border border-zinc-200 dark:border-zinc-700', 'opacity-60' => ! ($accepted[$s] ?? false)]) data-test="import-section" data-type="{{ $type->value }}">
                        <div class="flex items-center gap-3 p-4">
                            <flux:checkbox wire:model.live="accepted.{{ $s }}" data-test="import-section-accept" :aria-label="__('Import this section')" />
                            <flux:icon :name="$type->icon()" variant="mini" class="text-zinc-500" />
                            <flux:heading class="min-w-0 flex-1 truncate">{{ $type === ResumeSectionType::Custom && $section['title'] !== '' ? $section['title'] : $type->label() }}</flux:heading>
                            <flux:badge size="sm" color="zinc">{{ count($section['items']) }}</flux:badge>
                        </div>

                        @if ($accepted[$s] ?? false)
                            <div class="flex flex-col divide-y divide-zinc-100 border-t border-zinc-100 dark:divide-zinc-700 dark:border-zinc-700">
                                @foreach ($section['items'] as $i => $entry)
                                    <div class="flex flex-col gap-3 p-4" wire:key="item-{{ $s }}-{{ $i }}" data-test="import-item">
                                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                            @if ($type->hasField('title') || $type === ResumeSectionType::DrivingLicence)
                                                <flux:input size="sm" wire:model="draft.sections.{{ $s }}.items.{{ $i }}.title" :label="$type->fieldLabel('title')" data-test="import-item-title" />
                                            @endif
                                            @if ($type->hasField('subtitle'))
                                                <flux:input size="sm" wire:model="draft.sections.{{ $s }}.items.{{ $i }}.subtitle" :label="$type->fieldLabel('subtitle')" />
                                            @endif
                                            @if ($type->hasField('location'))
                                                <flux:input size="sm" wire:model="draft.sections.{{ $s }}.items.{{ $i }}.location" :label="__('Location')" />
                                            @endif
                                            @if ($type->hasField('url'))
                                                <flux:input size="sm" wire:model="draft.sections.{{ $s }}.items.{{ $i }}.url" type="url" :label="__('Link')" />
                                            @endif
                                            @if ($type->hasField('dates'))
                                                <flux:input size="sm" type="month" wire:model="draft.sections.{{ $s }}.items.{{ $i }}.start" :label="__('From')" />
                                                <div class="flex flex-col gap-2">
                                                    <flux:input size="sm" type="month" wire:model="draft.sections.{{ $s }}.items.{{ $i }}.end" :label="__('To')" />
                                                    <flux:checkbox wire:model="draft.sections.{{ $s }}.items.{{ $i }}.current" :label="__('Currently')" />
                                                </div>
                                            @endif
                                            @if ($type->hasField('level'))
                                                <flux:select size="sm" wire:model="draft.sections.{{ $s }}.items.{{ $i }}.level" :label="__('Level')">
                                                    <flux:select.option value="">{{ __('Not specified') }}</flux:select.option>
                                                    @foreach (SkillLevel::cases() as $level)
                                                        <flux:select.option :value="$level->value">{{ $level->label() }}</flux:select.option>
                                                    @endforeach
                                                </flux:select>
                                            @endif
                                            @if ($type->hasField('cefr'))
                                                <div class="flex flex-col gap-2">
                                                    <flux:select size="sm" wire:model="draft.sections.{{ $s }}.items.{{ $i }}.cefr" :label="__('Level (CEFR)')" data-test="import-item-cefr">
                                                        <flux:select.option value="">–</flux:select.option>
                                                        @foreach (LanguageLevel::values() as $level)
                                                            <flux:select.option :value="$level">{{ $level }}</flux:select.option>
                                                        @endforeach
                                                    </flux:select>
                                                    <flux:checkbox wire:model="draft.sections.{{ $s }}.items.{{ $i }}.native" :label="__('Mother tongue')" />
                                                </div>
                                            @endif
                                        </div>
                                        @if ($type->hasField('description'))
                                            <flux:textarea size="sm" rows="3" wire:model="draft.sections.{{ $s }}.items.{{ $i }}.description" :label="$type->fieldLabel('description')" />
                                        @endif
                                        <div>
                                            <flux:button size="xs" variant="ghost" icon="trash" wire:click="removeItem({{ $s }}, {{ $i }})" data-test="import-item-remove">{{ __('Remove entry') }}</flux:button>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @empty
                    <flux:text>{{ __('No sections were recognised. You can still import the personal information.') }}</flux:text>
                @endforelse

                <flux:error name="accepted" />

                {{-- Unde se salvează --}}
                <div class="flex flex-col gap-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" data-test="import-target">
                    <flux:radio.group wire:model.live="target" :label="__('Save to')">
                        <flux:radio value="new" :label="__('A new CV')" :disabled="! $this->canCreate" data-test="import-target-new" />
                        <flux:radio value="existing" :label="__('One of my CVs (adds the sections)')" :disabled="$this->resumes->isEmpty()" data-test="import-target-existing" />
                    </flux:radio.group>
                    @unless ($this->canCreate)
                        <flux:text size="sm">{{ __('You reached the limit of :count CVs. Delete one to create another.', ['count' => config('resumes.max_per_user')]) }}</flux:text>
                    @endunless

                    @if ($target === 'new')
                        <flux:input wire:model="title" :label="__('CV name')" data-test="import-title" />
                    @else
                        <flux:select wire:model="resumeId" :label="__('CV')" data-test="import-resume">
                            @foreach ($this->resumes as $resume)
                                <flux:select.option :value="$resume->id">{{ $resume->title }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    @endif

                    <div>
                        <flux:button type="submit" variant="primary" icon="check" data-test="import-apply">{{ __('Save to CV') }}</flux:button>
                    </div>
                </div>
            </form>
        </div>
    @endif
</section>
