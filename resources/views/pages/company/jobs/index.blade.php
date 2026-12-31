<?php

use App\Enums\JobStatus;
use App\Models\Company;
use App\Models\JobPost;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Job postings')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $status = '';

    public function mount(): void
    {
        $this->authorize('viewAny', JobPost::class);
    }

    public function updated(string $property): void
    {
        if ($property === 'status') {
            $this->resetPage();
        }
    }

    #[Computed]
    public function company(): ?Company
    {
        return Auth::user()->company();
    }

    /**
     * @return LengthAwarePaginator<int, JobPost>
     */
    #[Computed]
    public function jobs(): LengthAwarePaginator
    {
        return JobPost::query()
            ->where('company_id', $this->company?->id)
            ->with('creator')
            ->withCount(['applications' => fn ($query) => $query->active(), 'applications as new_applications_count' => fn ($query) => $query->active()->whereNull('seen_at')])
            ->when($this->status !== '', fn ($query) => $query->where('status', $this->status))
            ->latest('updated_at')
            ->paginate(15);
    }

    #[Computed]
    public function canCreate(): bool
    {
        return Auth::user()->can('create', JobPost::class);
    }

    public function publish(int $id): void
    {
        $job = $this->findOwned($id);
        $this->authorize('publish', $job);

        $job->publish();
        unset($this->jobs);

        Flux::toast(variant: 'success', text: __('The job posting is published until :date.', ['date' => $job->expires_at->isoFormat('ll')]));
    }

    public function close(int $id): void
    {
        $job = $this->findOwned($id);
        $this->authorize('close', $job);

        $job->close();
        unset($this->jobs);

        Flux::toast(text: __('The job posting is closed.'));
    }

    public function delete(int $id): void
    {
        $job = $this->findOwned($id);
        $this->authorize('delete', $job);

        $job->delete();
        unset($this->jobs);

        Flux::toast(text: __('Job posting deleted.'));
    }

    private function findOwned(int $id): JobPost
    {
        return JobPost::query()->where('company_id', $this->company?->id)->findOrFail($id);
    }
}; ?>

<section class="flex w-full max-w-5xl flex-col gap-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading size="xl" level="1">{{ __('Job postings') }}</flux:heading>
            <flux:subheading>{{ __('Publish openings for candidates in Romanian, Russian and English. Postings expire automatically.') }}</flux:subheading>
        </div>
        @if ($this->canCreate)
            <flux:button variant="primary" icon="plus" :href="route('company.jobs.create')" wire:navigate data-test="job-new">{{ __('New posting') }}</flux:button>
        @endif
    </div>

    <div class="flex flex-col gap-3 sm:flex-row">
        <flux:select wire:model.live="status" class="sm:max-w-56" :label="__('Status')" data-test="jobs-status-filter">
            <flux:select.option value="">{{ __('Any status') }}</flux:select.option>
            @foreach (JobStatus::cases() as $option)
                <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    @if ($this->jobs->isEmpty())
        <div class="flex flex-col items-center gap-3 rounded-xl border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-600" data-test="jobs-empty">
            <flux:icon.briefcase class="size-10 text-zinc-400" />
            <flux:heading>{{ __('No job postings yet') }}</flux:heading>
            <flux:text>{{ __('Create a draft, check it and publish it when you are ready.') }}</flux:text>
        </div>
    @else
        <div class="flex flex-col gap-3" data-test="jobs-list">
            @foreach ($this->jobs as $job)
                <div class="flex flex-col gap-3 rounded-xl border border-zinc-200 p-5 sm:flex-row sm:items-center sm:justify-between dark:border-zinc-700" wire:key="job-{{ $job->id }}" data-test="job-card">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <flux:heading class="truncate">
                                <flux:link :href="route('company.jobs.edit', $job)" wire:navigate variant="ghost">{{ $job->text('title', app()->getLocale()) }}</flux:link>
                            </flux:heading>
                            <flux:badge size="sm" :color="$job->status->color()" data-test="job-status">{{ $job->status->label() }}</flux:badge>
                        </div>
                        <flux:text size="sm" class="mt-1">
                            {{ collect([$job->location, $job->remote->label(), $job->employment_type?->label()])->filter()->implode(' · ') }}
                        </flux:text>
                        @if ($job->status === JobStatus::Published && $job->expires_at)
                            <flux:text size="sm">{{ __('Visible until :date', ['date' => $job->expires_at->isoFormat('ll')]) }}</flux:text>
                        @endif
                        @if ($job->status === JobStatus::Rejected)
                            <flux:callout variant="danger" icon="exclamation-triangle" class="mt-2" data-test="job-rejected-note">
                                <flux:callout.text>{{ __('Rejected by moderation: :note', ['note' => $job->moderation_note]) }}</flux:callout.text>
                            </flux:callout>
                        @endif
                    </div>

                    <flux:button size="sm" icon="users" :href="route('company.jobs.applications', $job)" wire:navigate data-test="job-applications-button">
                        {{ __('Applications') }}: {{ $job->applications_count }}
                        @if ($job->new_applications_count)
                            <flux:badge size="sm" color="emerald" data-test="job-new-applications">{{ trans_choice(':count new|:count new', $job->new_applications_count) }}</flux:badge>
                        @endif
                    </flux:button>

                    <flux:dropdown align="end">
                        <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" :aria-label="__('Actions')" data-test="job-actions" />
                        <flux:menu>
                            <flux:menu.item icon="pencil-square" :href="route('company.jobs.edit', $job)" wire:navigate>{{ __('Edit') }}</flux:menu.item>
                            <flux:menu.item icon="users" :href="route('company.jobs.applications', $job)" wire:navigate data-test="job-applications">{{ __('Applications') }}</flux:menu.item>
                            @can('publish', $job)
                                <flux:menu.item icon="paper-airplane" wire:click="publish({{ $job->id }})" data-test="job-publish">
                                    {{ $job->status === JobStatus::Published ? __('Extend') : __('Publish') }}
                                </flux:menu.item>
                            @endcan
                            @can('close', $job)
                                <flux:menu.item icon="archive-box" wire:click="close({{ $job->id }})" data-test="job-close">{{ __('Close') }}</flux:menu.item>
                            @endcan
                            @if ($job->status === JobStatus::Published)
                                <flux:menu.item icon="arrow-top-right-on-square" :href="route('jobs.show', ['locale' => app()->getLocale(), 'job' => $job->id])" target="_blank">{{ __('Open public page') }}</flux:menu.item>
                            @endif
                            @can('delete', $job)
                                <flux:menu.item variant="danger" icon="trash" wire:click="delete({{ $job->id }})" wire:confirm="{{ __('Delete this job posting?') }}" data-test="job-delete">{{ __('Delete') }}</flux:menu.item>
                            @endcan
                        </flux:menu>
                    </flux:dropdown>
                </div>
            @endforeach
        </div>

        <div>{{ $this->jobs->links() }}</div>
    @endif
</section>
