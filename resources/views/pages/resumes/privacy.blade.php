<?php

use App\Enums\PostCategory;
use App\Models\Resume;
use App\Resumes\ResumeRenderer;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Setările de confidențialitate ale unui CV (docs/PLAN.md §6) și previzualizarea „cum mă vede un vizitator”.
 * Previzualizarea folosește setările din formular (chiar nesalvate), cu același filtru ca pagina publică.
 */
new class extends Component {
    #[Locked]
    public int $resumeId;

    public string $mode = 'private';

    public bool $show_email = false;

    public bool $show_phone = false;

    public bool $show_address = false;

    public bool $show_birth_date = false;

    public bool $show_photo = true;

    public bool $show_last_name = true;

    public bool $hide_in_search = true;

    public string $previewLocale = '';

    public ?string $category = null;

    public bool $visible_to_companies = false;

    public function mount(Resume $resume): void
    {
        $this->authorize('update', $resume);

        $this->resumeId = $resume->id;
        $this->previewLocale = $resume->default_locale;
        $this->fillFrom($resume);
    }

    public function rendering(\Illuminate\View\View $view): void
    {
        $view->title(__('Privacy').' – '.$this->resume->title);
    }

    #[Computed]
    public function resume(): Resume
    {
        $resume = Resume::with(['personal', 'sections.items'])->findOrFail($this->resumeId);
        $this->authorize('update', $resume);

        return $resume;
    }

    /**
     * Setările din formular, în formatul coloanei `privacy`.
     *
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        $settings = ['mode' => in_array($this->mode, Resume::MODES, true) ? $this->mode : 'private'];

        foreach (Resume::PRIVACY_FLAGS as $flag) {
            $settings[$flag] = (bool) $this->{$flag};
        }

        return $settings;
    }

    public function updatedPreviewLocale(string $value): void
    {
        if (! in_array($value, $this->resume->enabled_locales, true)) {
            $this->previewLocale = $this->resume->default_locale;
        }
    }

    public function save(): void
    {
        $resume = $this->resume;

        $this->validate([
            'mode' => ['required', Rule::in(Resume::MODES)],
            'category' => ['nullable', Rule::enum(PostCategory::class)],
            'visible_to_companies' => ['boolean'],
            ...array_fill_keys(Resume::PRIVACY_FLAGS, ['boolean']),
        ]);

        $resume->update([
            'privacy' => array_merge($resume->privacySettings(), $this->settings()),
            'category' => $this->category ?: null,
            'visible_to_companies' => $this->visible_to_companies,
        ]);
        unset($this->resume);
        $this->fillFrom($this->resume);

        Flux::toast(variant: 'success', text: match ($this->mode) {
            'public' => __('Saved. Your CV is public.'),
            'link_only' => __('Saved. Only people with the link can open your CV.'),
            default => __('Saved. Your CV is private.'),
        });
    }

    private function fillFrom(Resume $resume): void
    {
        $privacy = $resume->privacySettings();
        $this->mode = (string) $privacy['mode'];
        $this->category = $resume->category?->value;
        $this->visible_to_companies = $resume->visible_to_companies;

        foreach (Resume::PRIVACY_FLAGS as $flag) {
            $this->{$flag} = (bool) $privacy[$flag];
        }
    }
}; ?>

@php
    $resume = $this->resume;
    $saved = $resume->privacySettings();
    $dirty = $saved != array_merge($saved, $this->settings())
        || $visible_to_companies !== $resume->visible_to_companies
        || ($category ?: null) !== $resume->category?->value;
    $renderer = app(ResumeRenderer::class);
    $cv = $renderer->viewModel($resume, $previewLocale, privacy: $this->settings());
    $photoUrl = $resume->photo_path ? route('resumes.photo', ['resume' => $resume, 'v' => substr(md5($resume->photo_path), 0, 8)]) : null;
    $modes = [
        'public' => ['icon' => 'globe-alt', 'label' => __('Public'), 'text' => __('Anyone with the link can open it. Search engines can index it if you allow it below.')],
        'link_only' => ['icon' => 'link', 'label' => __('Link only'), 'text' => __('Only people you give the link to can open it. Never indexed by search engines.')],
        'private' => ['icon' => 'lock-closed', 'label' => __('Private'), 'text' => __('Nobody else can open it: visitors get “page not found”.')],
    ];
    $fields = [
        'show_email' => [__('Show email'), __('When hidden, visitors can write to you through a contact form without seeing your address.')],
        'show_phone' => [__('Show phone'), null],
        'show_address' => [__('Show address'), __('City and country stay visible.')],
        'show_birth_date' => [__('Show date of birth'), null],
        'show_photo' => [__('Show photo'), null],
        'show_last_name' => [__('Show full last name'), __('When hidden, only the initial is shown, for example “Ion P.”.')],
    ];
@endphp
<div class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <flux:breadcrumbs class="mb-1">
                <flux:breadcrumbs.item :href="route('resumes.index')" wire:navigate>{{ __('My CVs') }}</flux:breadcrumbs.item>
                <flux:breadcrumbs.item :href="route('resumes.edit', $resume)" wire:navigate>{{ $resume->title }}</flux:breadcrumbs.item>
                <flux:breadcrumbs.item>{{ __('Privacy') }}</flux:breadcrumbs.item>
            </flux:breadcrumbs>
            <flux:heading size="xl" level="1">{{ __('Privacy and publishing') }}</flux:heading>
            <flux:subheading>{{ __('Choose who can open your CV and which personal data visitors see. Hidden data never reaches the public page or the PDF.') }}</flux:subheading>
        </div>
        <flux:button size="sm" icon="pencil-square" :href="route('resumes.edit', $resume)" wire:navigate>{{ __('Back to editor') }}</flux:button>
    </div>

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
        <form wire:submit="save" class="flex min-w-0 flex-col gap-6" data-test="privacy-form">
            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:heading size="lg" class="mb-4">{{ __('Who can open the CV') }}</flux:heading>
                <div class="flex flex-col gap-3" role="radiogroup" aria-label="{{ __('Who can open the CV') }}">
                    @foreach ($modes as $value => $option)
                        <label wire:key="mode-{{ $value }}" @class(['flex cursor-pointer items-start gap-3 rounded-lg border-2 p-3 transition', 'border-blue-600 bg-blue-50 dark:bg-blue-950' => $mode === $value, 'border-zinc-200 hover:border-zinc-400 dark:border-zinc-700' => $mode !== $value]) data-test="mode-{{ $value }}">
                            <input type="radio" wire:model.live="mode" value="{{ $value }}" class="mt-1 size-4 accent-blue-600">
                            <flux:icon :name="$option['icon']" variant="mini" class="mt-0.5 shrink-0 text-zinc-500" />
                            <span class="min-w-0">
                                <span class="block text-sm font-medium text-zinc-900 dark:text-white">{{ $option['label'] }}</span>
                                <span class="block text-sm text-zinc-500 dark:text-zinc-400">{{ $option['text'] }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>

                @if ($mode === 'public')
                    <div class="mt-4">
                        <flux:checkbox wire:model.live="hide_in_search" :label="__('Hide from search engines')" :description="__('Google and other search engines will not index the page. The link keeps working.')" data-test="flag-hide_in_search" />
                    </div>
                @endif
            </div>

            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:heading size="lg" class="mb-1">{{ __('What visitors see') }}</flux:heading>
                <flux:text class="mb-4">{{ __('You always see the full version when you are logged in.') }}</flux:text>
                <div class="flex flex-col gap-4">
                    @foreach ($fields as $flag => [$label, $help])
                        <flux:switch wire:model.live="{{ $flag }}" :label="$label" :description="$help" align="left" data-test="flag-{{ $flag }}" />
                    @endforeach
                </div>
            </div>

            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700" data-test="companies-visibility">
                <flux:heading size="lg" class="mb-4">{{ __('Get found by companies') }}</flux:heading>
                <flux:switch wire:model.live="visible_to_companies" :label="__('Companies can find my CV')" :description="__('Verified companies can find this CV in their candidate search and write to you on the platform. They see only what visitors see.')" align="left" data-test="visible-to-companies" />
                @if ($visible_to_companies && $mode === 'private')
                    <flux:callout variant="warning" icon="lock-closed" class="mt-4" data-test="visible-needs-publish">
                        <flux:callout.text>{{ __('The CV is private, so companies will not find it. Choose “Public” or “Link only” above.') }}</flux:callout.text>
                    </flux:callout>
                @endif
            </div>

            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700" data-test="telegram-category">
                <flux:heading size="lg" class="mb-1">{{ __('Category') }}</flux:heading>
                <flux:text class="mb-4">{{ __('Companies filter candidates by category. Public CVs are also shared in the Telegram group, in the topic of the category; private and link-only CVs are never shared there.') }}</flux:text>
                <flux:select wire:model.live="category" :label="__('Category')" data-test="resume-category">
                    <flux:select.option value="">{{ __('No category') }}</flux:select.option>
                    @foreach (PostCategory::cases() as $option)
                        <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <flux:button type="submit" variant="primary" data-test="privacy-save">{{ __('Save') }}</flux:button>
                @if ($dirty)
                    <flux:badge color="amber" icon="exclamation-triangle" data-test="privacy-unsaved">{{ __('Unsaved changes') }}</flux:badge>
                @endif
            </div>

            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700" data-test="public-links">
                <flux:heading size="lg" class="mb-1">{{ __('Public links') }}</flux:heading>
                @if ($saved['mode'] === 'private')
                    <flux:text>{{ __('The CV is private. Choose “Public” or “Link only” and save to share it.') }}</flux:text>
                @else
                    <flux:text class="mb-4">{{ __('One link per CV language. Share the one in the language of the company.') }}</flux:text>
                    <div class="flex flex-col gap-3">
                        @foreach (\App\Enums\Locale::cases() as $lang)
                            @continue (! in_array($lang->value, $resume->enabled_locales, true))
                            @php($url = route('resumes.public', ['locale' => $lang->value, 'slug' => $resume->slug]))
                            <div class="flex items-center gap-2" wire:key="link-{{ $lang->value }}">
                                <flux:badge size="sm" class="w-10 shrink-0 justify-center">{{ strtoupper($lang->value) }}</flux:badge>
                                <flux:input :value="$url" readonly copyable class="min-w-0 flex-1" :aria-label="__('Public link').' '.$lang->nativeName()" data-test="public-link-{{ $lang->value }}" />
                                <flux:button size="sm" variant="ghost" icon="arrow-top-right-on-square" :href="$url" target="_blank" :aria-label="__('Open')" />
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </form>

        <div class="min-w-0 xl:sticky xl:top-6 xl:self-start">
            <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                <flux:heading>{{ __('How visitors see your CV') }}</flux:heading>
                <div class="flex items-center gap-2">
                    @if (count($resume->enabled_locales) > 1)
                        <flux:select wire:model.live="previewLocale" size="sm" class="w-36" :aria-label="__('Preview language')" data-test="preview-locale">
                            @foreach ($resume->enabled_locales as $code)
                                <flux:select.option :value="$code">{{ \App\Enums\Locale::from($code)->nativeName() }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    @endif
                    @if ($saved['mode'] !== 'private')
                        <flux:button size="sm" icon="eye" :href="route('resumes.public', ['locale' => $previewLocale, 'slug' => $resume->slug])" target="_blank" data-test="open-public">{{ __('Open public page') }}</flux:button>
                    @endif
                </div>
            </div>
            @if ($mode === 'private')
                <flux:callout icon="lock-closed" class="mb-3" data-test="preview-private">
                    <flux:callout.text>{{ __('Private: visitors cannot open this CV. The preview shows what they would see after you publish it.') }}</flux:callout.text>
                </flux:callout>
            @endif
            <div class="max-h-[80vh] overflow-y-auto rounded-xl border border-zinc-200 bg-white text-zinc-900 shadow-sm dark:border-zinc-700" data-test="visitor-preview">
                {!! $renderer->html($cv, $photoUrl) !!}
            </div>
        </div>
    </div>
</div>
