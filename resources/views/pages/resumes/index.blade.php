<?php

use App\Enums\Locale;
use App\Models\Resume;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('My CVs')] class extends Component {
    public string $title = '';

    public string $locale = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Resume::class);
        $this->locale = Auth::user()->locale ?: Locale::default()->value;
    }

    /**
     * @return Collection<int, Resume>
     */
    #[Computed]
    public function resumes(): Collection
    {
        return Auth::user()->resumes()->with(['personal', 'sections.items'])->withCount('sections')->latest('updated_at')->get();
    }

    #[Computed]
    public function canCreate(): bool
    {
        return Auth::user()->can('create', Resume::class);
    }

    public function create(): void
    {
        $this->authorize('create', Resume::class);

        $data = $this->validate([
            'title' => ['required', 'string', 'max:120'],
            'locale' => ['required', Rule::in(Locale::values())],
        ], [], ['title' => __('CV name'), 'locale' => __('CV language')]);

        $resume = Auth::user()->resumes()->create([
            'title' => $data['title'],
            'default_locale' => $data['locale'],
            'enabled_locales' => [$data['locale']],
        ]);
        $resume->initialize();

        $this->redirectRoute('resumes.edit', $resume, navigate: true);
    }

    public function duplicate(int $id): void
    {
        $resume = $this->findOwned($id);
        $this->authorize('create', Resume::class);

        $resume->duplicate(__(':title (copy)', ['title' => $resume->title]));
        unset($this->resumes, $this->canCreate);

        Flux::toast(variant: 'success', text: __('CV duplicated.'));
    }

    public function delete(int $id): void
    {
        $resume = $this->findOwned($id);
        $this->authorize('delete', $resume);

        $resume->delete();
        unset($this->resumes, $this->canCreate);

        Flux::toast(text: __('CV deleted.'));
    }

    private function findOwned(int $id): Resume
    {
        return Auth::user()->resumes()->findOrFail($id);
    }
}; ?>

<section class="flex w-full max-w-5xl flex-col gap-8">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading size="xl" level="1">{{ __('My CVs') }}</flux:heading>
            <flux:subheading>{{ __('Create several CVs, for example one per job type, and keep them up to date.') }}</flux:subheading>
        </div>
        <div class="flex flex-wrap gap-2">
            <flux:button icon="arrow-up-tray" :href="route('resumes.import')" wire:navigate data-test="resume-import">{{ __('Import from LinkedIn or PDF') }}</flux:button>
            @if ($this->canCreate)
                <flux:modal.trigger name="create-resume">
                    <flux:button variant="primary" icon="plus" data-test="resume-new">{{ __('New CV') }}</flux:button>
                </flux:modal.trigger>
            @endif
        </div>
    </div>

    @unless ($this->canCreate)
        <flux:callout icon="information-circle" data-test="resume-limit">
            <flux:callout.text>{{ __('You reached the limit of :count CVs. Delete one to create another.', ['count' => config('resumes.max_per_user')]) }}</flux:callout.text>
        </flux:callout>
    @endunless

    @if ($this->resumes->isEmpty())
        <div class="flex flex-col items-center gap-3 rounded-xl border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-600" data-test="resumes-empty">
            <flux:icon.document-text class="size-10 text-zinc-400" />
            <flux:heading>{{ __('You have no CV yet') }}</flux:heading>
            <flux:text>{{ __('Start with a blank Europass-style CV. You can add sections, reorder them and see the preview as you go.') }}</flux:text>
        </div>
    @else
        <div class="grid gap-4 md:grid-cols-2" data-test="resumes-list">
            @foreach ($this->resumes as $resume)
                <div class="flex flex-col gap-3 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700" wire:key="resume-{{ $resume->id }}" data-test="resume-card">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <flux:heading class="truncate">
                                <flux:link :href="route('resumes.edit', $resume)" wire:navigate variant="ghost">{{ $resume->title }}</flux:link>
                            </flux:heading>
                            <flux:text class="truncate">{{ $resume->personal?->fullName() }}</flux:text>
                        </div>
                        <flux:dropdown align="end">
                            <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" :aria-label="__('Actions')" data-test="resume-actions" />
                            <flux:menu>
                                <flux:menu.item icon="pencil-square" :href="route('resumes.edit', $resume)" wire:navigate>{{ __('Edit') }}</flux:menu.item>
                                <flux:menu.item icon="shield-check" :href="route('resumes.privacy', $resume)" wire:navigate data-test="resume-privacy-link">{{ __('Privacy') }}</flux:menu.item>
                                <flux:menu.item icon="language" :href="route('resumes.translate', $resume)" wire:navigate data-test="resume-translate-link">{{ __('Translations') }}</flux:menu.item>
                                <flux:menu.item icon="paper-airplane" :href="route('resumes.send', $resume)" wire:navigate data-test="resume-send-link">{{ __('Send by email') }}</flux:menu.item>
                                <flux:menu.item icon="chart-bar" :href="route('stats', ['cv' => $resume->id])" wire:navigate data-test="resume-stats-link">{{ __('Statistics') }}</flux:menu.item>
                                @if ($resume->mode() !== 'private')
                                    <flux:menu.item icon="eye" :href="route('resumes.public', ['locale' => $resume->default_locale, 'slug' => $resume->slug])" target="_blank">{{ __('Open public page') }}</flux:menu.item>
                                @endif
                                @if ($this->canCreate)
                                    <flux:menu.item icon="document-duplicate" wire:click="duplicate({{ $resume->id }})" data-test="resume-duplicate">{{ __('Duplicate') }}</flux:menu.item>
                                @endif
                                <flux:menu.item variant="danger" icon="trash" wire:click="delete({{ $resume->id }})" wire:confirm="{{ __('Delete this CV?') }}" data-test="resume-delete">{{ __('Delete') }}</flux:menu.item>
                            </flux:menu>
                        </flux:dropdown>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 text-sm">
                        <x-resume-completion :resume="$resume" :link="true" />
                        <x-resume-mode-badge :mode="$resume->mode()" />
                        <span class="text-zinc-500">{{ trans_choice(':count section|:count sections', $resume->sections_count) }}</span>
                    </div>
                    <flux:text size="sm" class="mt-auto">{{ __('Updated :date', ['date' => $resume->updated_at?->diffForHumans()]) }}</flux:text>
                </div>
            @endforeach
        </div>
    @endif

    <flux:modal name="create-resume" class="w-full max-w-md">
        <form wire:submit="create" class="flex flex-col gap-5">
            <div>
                <flux:heading size="lg">{{ __('New CV') }}</flux:heading>
                <flux:text>{{ __('The name is only for you, for example “Developer CV”.') }}</flux:text>
            </div>
            <flux:input wire:model="title" :label="__('CV name')" required autofocus data-test="resume-title" />
            <flux:select wire:model="locale" :label="__('CV language')" :description:trailing="__('You can add translations later.')" data-test="resume-locale">
                @foreach (Locale::cases() as $lang)
                    <flux:select.option :value="$lang->value">{{ $lang->nativeName() }}</flux:select.option>
                @endforeach
            </flux:select>
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" data-test="resume-create">{{ __('Create CV') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
