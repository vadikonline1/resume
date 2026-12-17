<?php

use App\Enums\CompanyRole;
use App\Enums\JobStatus;
use App\Livewire\Forms\JobPostForm;
use App\Models\JobPost;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Job posting')] class extends Component {
    public JobPostForm $form;

    public ?JobPost $job = null;

    public function mount(?JobPost $job = null): void
    {
        if ($job) {
            $this->authorize('update', $job);
            $this->job = $job;
            $this->form->fillFrom($job);
        } else {
            $this->authorize('create', JobPost::class);
        }
    }

    #[Computed]
    public function canPublish(): bool
    {
        return $this->job === null
            ? true
            : Auth::user()->can('publish', $this->job);
    }

    /**
     * Salvează ciorna sau modificările; statusul rămâne cel curent (nou: ciornă).
     */
    public function save(): void
    {
        $this->persist(publish: false);
    }

    public function publish(): void
    {
        $this->persist(publish: true);
    }

    private function persist(bool $publish): void
    {
        $this->form->prepare();
        $this->form->validate();

        $user = Auth::user();
        $isNew = $this->job === null;

        if ($isNew) {
            $this->authorize('create', JobPost::class);

            $job = new JobPost([
                ...$this->form->attributes(),
                'company_id' => $user->company()->id,
                'created_by' => $user->id,
                'source' => 'ui',
                'status' => JobStatus::Draft,
            ]);
        } else {
            $this->authorize('update', $this->job);
            $job = $this->job;
            $job->fill($this->form->attributes());
        }

        if ($publish) {
            $this->authorize('publish', $job);
        }

        $job->setTranslations('title', $this->form->translations('title'));
        $job->setTranslations('description', $this->form->translations('description'));
        $job->save();
        $this->job = $job;

        if ($publish) {
            $job->publish();

            $this->redirectRoute('company.jobs', navigate: true);

            return;
        }

        if ($isNew) {
            // După prima salvare, pagina devine de editare (un refresh nu creează un al doilea anunț).
            $this->redirectRoute('company.jobs.edit', ['job' => $job], navigate: true);

            return;
        }

        Flux::toast(variant: 'success', text: __('Job posting saved.'));
    }
}; ?>

<section class="flex w-full max-w-3xl flex-col gap-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading size="xl" level="1">{{ $this->job ? __('Edit job posting') : __('New job posting') }}</flux:heading>
            <flux:subheading>{{ __('Fill in the main language (Romanian) and, if you can, Russian and English.') }}</flux:subheading>
        </div>
        @if ($this->job)
            <flux:badge :color="$this->job->status->color()" data-test="job-form-status">{{ $this->job->status->label() }}</flux:badge>
        @endif
    </div>

    @if ($this->job?->status === JobStatus::Rejected)
        <flux:callout variant="danger" icon="exclamation-triangle" data-test="job-form-rejected">
            <flux:callout.heading>{{ __('This posting was rejected by moderation') }}</flux:callout.heading>
            <flux:callout.text>{{ $this->job->moderation_note }}</flux:callout.text>
            <flux:callout.text>{{ __('Edit the posting as needed. It can be published again after the moderator restores it.') }}</flux:callout.text>
        </flux:callout>
    @endif

    <form wire:submit="save" class="flex flex-col gap-6" data-test="job-form">
        <flux:card class="flex flex-col gap-5">
            <flux:heading>{{ __('Position') }}</flux:heading>

            <div x-data="{ lang: 'ro' }" class="flex flex-col gap-5" data-test="job-lang-tabs">
                <div role="tablist" aria-label="{{ __('Language') }}" class="flex flex-wrap gap-1 border-b border-zinc-200 dark:border-zinc-700">
                    @foreach (['ro' => 'Română', 'ru' => 'Русский', 'en' => 'English'] as $code => $label)
                        <button type="button" role="tab" x-on:click="lang = '{{ $code }}'" :aria-selected="lang === '{{ $code }}'" :class="lang === '{{ $code }}' ? 'border-b-2 border-zinc-900 font-semibold text-zinc-900 dark:border-white dark:text-white' : 'text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200'" class="-mb-px px-3 py-2 text-sm" data-test="job-lang-{{ $code }}">{{ $label }}</button>
                    @endforeach
                </div>

                <div x-show="lang === 'ro'" role="tabpanel" class="flex flex-col gap-5">
                    <flux:input wire:model="form.title.ro" :label="__('Job title (Romanian)')" required maxlength="150" data-test="job-title-ro" />
                    <x-rich-text wire:model="form.description.ro" :label="__('Description (Romanian)')" wire:key="job-description-ro" data-test="job-description-ro" />
                </div>
                <div x-show="lang === 'ru'" x-cloak role="tabpanel" class="flex flex-col gap-5">
                    <flux:input wire:model="form.title.ru" :label="__('Job title (Russian)')" maxlength="150" :description="__('Optional. Without it, candidates see the Romanian text.')" data-test="job-title-ru" />
                    <x-rich-text wire:model="form.description.ru" :label="__('Description (Russian)')" wire:key="job-description-ru" data-test="job-description-ru" />
                </div>
                <div x-show="lang === 'en'" x-cloak role="tabpanel" class="flex flex-col gap-5">
                    <flux:input wire:model="form.title.en" :label="__('Job title (English)')" maxlength="150" :description="__('Optional. Without it, candidates see the Romanian text.')" data-test="job-title-en" />
                    <x-rich-text wire:model="form.description.en" :label="__('Description (English)')" wire:key="job-description-en" data-test="job-description-en" />
                </div>
            </div>
        </flux:card>

        <flux:card class="grid gap-5 sm:grid-cols-2">
            <flux:heading class="sm:col-span-2">{{ __('Details') }}</flux:heading>
            <flux:input wire:model="form.location" :label="__('Location')" :placeholder="__('e.g. Chișinău')" maxlength="150" data-test="job-location" />
            <flux:select wire:model="form.remote" :label="__('Work mode')" data-test="job-remote">
                @foreach (\App\Enums\JobRemote::cases() as $mode)
                    <flux:select.option :value="$mode->value">{{ $mode->label() }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model="form.employment_type" :label="__('Employment type')" data-test="job-employment">
                <flux:select.option value="">{{ __('Not specified') }}</flux:select.option>
                @foreach (\App\Enums\EmploymentType::cases() as $type)
                    <flux:select.option :value="$type->value">{{ $type->label() }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model="form.category" :label="__('Category')" data-test="job-category">
                <flux:select.option value="">{{ __('No category') }}</flux:select.option>
                @foreach (\App\Enums\PostCategory::cases() as $category)
                    <flux:select.option :value="$category->value">{{ $category->label() }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model="form.currency" :label="__('Salary currency')" data-test="job-currency">
                <flux:select.option value="">{{ __('Not specified') }}</flux:select.option>
                @foreach (config('jobs.currencies') as $currency)
                    <flux:select.option :value="$currency">{{ $currency }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input wire:model="form.salary_min" type="number" min="0" :label="__('Salary from')" data-test="job-salary-min" />
            <flux:input wire:model="form.salary_max" type="number" min="0" :label="__('Salary to')" data-test="job-salary-max" />
        </flux:card>

        <flux:card class="flex flex-col gap-5">
            <flux:heading>{{ __('How to apply') }}</flux:heading>
            <flux:text size="sm">{{ __('Give at least one way to apply. Candidates see it on the public posting.') }}</flux:text>
            <flux:input wire:model="form.apply_url" type="url" :label="__('Application link')" placeholder="https://" data-test="job-apply-url" />
            <flux:input wire:model="form.apply_email" type="email" :label="__('Application email')" data-test="job-apply-email" />
        </flux:card>

        <div class="flex flex-wrap items-center justify-end gap-3">
            <flux:button :href="route('company.jobs')" variant="ghost" wire:navigate>{{ __('Back to postings') }}</flux:button>
            <flux:button type="submit" data-test="job-save">{{ __('Save') }}</flux:button>
            @if ($this->canPublish)
                <flux:button type="button" variant="primary" wire:click="publish" data-test="job-publish-form">
                    {{ $this->job?->status === JobStatus::Published ? __('Save and extend') : __('Publish') }}
                </flux:button>
            @endif
        </div>
    </form>
</section>
