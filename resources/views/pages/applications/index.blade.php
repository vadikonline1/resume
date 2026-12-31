<?php

use App\Applications\ApplicationTimeline;
use App\Enums\ApplicationStatus;
use App\Models\JobApplication;
use App\Models\ResumeSend;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Toate candidaturile persoanei într-un loc (docs/PLAN.md §14A): cele de pe platformă și CV-urile trimise pe email.
 */
new #[Title('My applications')] class extends Component {
    use WithPagination;

    /** platform | email */
    #[Url(except: 'platform')]
    public string $tab = 'platform';

    #[Url(except: '')]
    public string $status = '';

    public function updated(string $property): void
    {
        if ($property === 'status') {
            $this->resetPage();
        }
    }

    public function showTab(string $tab): void
    {
        $this->tab = $tab === 'email' ? 'email' : 'platform';
        $this->status = '';
        $this->resetPage();
    }

    /**
     * Anunțurile închise sau șterse rămân în listă: candidatul își păstrează istoricul.
     *
     * @return LengthAwarePaginator<int, JobApplication>
     */
    #[Computed]
    public function applications(): LengthAwarePaginator
    {
        return JobApplication::query()
            ->where('user_id', auth()->id())
            ->when(ApplicationStatus::tryFrom($this->status), fn ($query, $status) => $query->where('status', $status->value))
            ->with(['job' => fn ($query) => $query->withTrashed()->with('company'), 'resume:id,title', 'events'])
            ->withCount(['events as opens_count' => fn ($query) => $query->where('type', 'opened')])
            ->latest('id')
            ->paginate(15);
    }

    /**
     * @return LengthAwarePaginator<int, ResumeSend>
     */
    #[Computed]
    public function sends(): LengthAwarePaginator
    {
        return ResumeSend::query()
            ->where('user_id', auth()->id())
            ->with(['resume:id,title', 'events'])
            ->withCount(['events as opens_count' => fn ($query) => $query->where('type', 'opened')])
            ->latest('id')
            ->paginate(15);
    }

    /**
     * Numărul de candidaturi pe status, pentru rezumatul de sus.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function totals(): array
    {
        return JobApplication::query()
            ->where('user_id', auth()->id())
            ->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    public function withdraw(int $id, ApplicationTimeline $timeline): void
    {
        $application = JobApplication::query()->where('user_id', auth()->id())->findOrFail($id);
        $this->authorize('withdraw', $application);

        $timeline->withdrawn($application);
        unset($this->applications, $this->totals);

        Flux::toast(text: __('The application was withdrawn. The company can no longer open your CV from it.'));
    }
}; ?>

<section class="flex w-full max-w-5xl flex-col gap-6" data-test="my-applications">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading size="xl" level="1">{{ __('My applications') }}</flux:heading>
            <flux:subheading>{{ __('Follow every job you applied to and every CV you sent by email.') }}</flux:subheading>
        </div>
        <flux:button variant="primary" icon="magnifying-glass" :href="route('jobs.index', app()->getLocale())" data-test="applications-find-jobs">{{ __('Find jobs') }}</flux:button>
    </div>

    <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4" data-test="applications-totals">
        @foreach (ApplicationStatus::platformStages() as $stage)
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ $stage->label() }}</dt>
                <dd class="mt-1 text-2xl font-semibold tabular-nums text-zinc-900 dark:text-white">{{ $this->totals[$stage->value] ?? 0 }}</dd>
            </div>
        @endforeach
    </dl>

    <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="flex rounded-lg border border-zinc-200 p-0.5 dark:border-zinc-700" role="group" aria-label="{{ __('Application type') }}">
            @foreach (['platform' => __('On the platform'), 'email' => __('Sent by email')] as $key => $label)
                <button type="button" wire:click="showTab('{{ $key }}')" aria-pressed="{{ $tab === $key ? 'true' : 'false' }}" data-test="applications-tab-{{ $key }}"
                    @class(['rounded-md px-3 py-1.5 text-sm font-medium', 'bg-zinc-900 text-white dark:bg-white dark:text-zinc-900' => $tab === $key, 'text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-700' => $tab !== $key])>{{ $label }}</button>
            @endforeach
        </div>
        @if ($tab === 'platform')
            <flux:select wire:model.live="status" size="sm" class="w-full sm:w-56" :label="__('Status')" data-test="applications-status-filter">
                <flux:select.option value="">{{ __('Any status') }}</flux:select.option>
                @foreach ([...ApplicationStatus::platformStages(), ApplicationStatus::Withdrawn] as $option)
                    <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        @endif
    </div>

    @if ($tab === 'platform')
        @forelse ($this->applications as $application)
            @php($job = $application->job)
            <article class="flex flex-col gap-3 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700" wire:key="application-{{ $application->id }}" data-test="my-application">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="min-w-0">
                        <flux:heading>
                            @if ($job->isListed() && ! $job->trashed())
                                <a href="{{ route('jobs.show', ['locale' => app()->getLocale(), 'job' => $job->id]) }}" class="hover:underline">{{ $job->text('title', app()->getLocale()) }}</a>
                            @else
                                {{ $job->text('title', app()->getLocale()) }}
                            @endif
                        </flux:heading>
                        <flux:text size="sm">{{ collect([$job->company->name, $application->resume?->title])->filter()->implode(' · ') }}</flux:text>
                        <flux:text size="sm">
                            {{ __('Applied :date', ['date' => $application->created_at->isoFormat('ll')]) }}
                            · {{ $application->opens_count > 0 ? trans_choice('CV opened :count time|CV opened :count times', $application->opens_count) : __('CV not opened yet') }}
                        </flux:text>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        @if (! $job->isListed() || $job->trashed())
                            <flux:badge size="sm" color="zinc" data-test="my-application-closed">{{ __('Posting closed') }}</flux:badge>
                        @endif
                        <flux:badge size="sm" :color="$application->status->color()" data-test="my-application-status">{{ $application->status->label() }}</flux:badge>
                    </div>
                </div>
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <details class="min-w-0 flex-1 text-sm" data-test="my-application-timeline">
                        <summary class="cursor-pointer text-zinc-600 dark:text-zinc-400">{{ __('Application timeline') }}</summary>
                        <div class="mt-2">@include('partials.application-timeline', ['events' => $application->events])</div>
                    </details>
                    @can('withdraw', $application)
                        <flux:button size="sm" variant="ghost" icon="arrow-uturn-left" wire:click="withdraw({{ $application->id }})" wire:confirm="{{ __('Withdraw this application? The company will no longer see it.') }}" data-test="my-application-withdraw">{{ __('Withdraw') }}</flux:button>
                    @endcan
                </div>
            </article>
        @empty
            <div class="flex flex-col items-center gap-3 rounded-xl border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-600" data-test="my-applications-empty">
                <flux:icon.briefcase class="size-10 text-zinc-400" />
                <flux:text>{{ $status === '' ? __('You have not applied to any job posting yet.') : __('No applications with this status.') }}</flux:text>
            </div>
        @endforelse
        <div>{{ $this->applications->links() }}</div>
    @else
        @forelse ($this->sends as $send)
            <article class="flex flex-col gap-3 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700" wire:key="send-{{ $send->id }}" data-test="my-send">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="min-w-0">
                        <flux:heading class="break-all">{{ $send->recipient_email }}</flux:heading>
                        <flux:text size="sm">{{ collect([$send->subject, $send->resume?->title])->filter()->implode(' · ') }}</flux:text>
                        <flux:text size="sm">
                            {{ $send->created_at->isoFormat('ll') }}
                            · {{ $send->opens_count > 0 ? trans_choice('CV opened :count time|CV opened :count times', $send->opens_count) : __('CV not opened yet') }}
                        </flux:text>
                    </div>
                    @if ($send->response)
                        <flux:badge size="sm" :color="$send->response->color()">{{ $send->response->label() }}</flux:badge>
                    @else
                        <flux:badge size="sm" color="zinc">{{ match ($send->status) { ResumeSend::STATUS_SENT => __('Awaiting reply'), ResumeSend::STATUS_QUEUED => __('In queue'), default => __('Not sent') } }}</flux:badge>
                    @endif
                </div>
                <details class="text-sm">
                    <summary class="cursor-pointer text-zinc-600 dark:text-zinc-400">{{ __('Application timeline') }}</summary>
                    <div class="mt-2">@include('partials.application-timeline', ['events' => $send->events])</div>
                </details>
            </article>
        @empty
            <div class="flex flex-col items-center gap-3 rounded-xl border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-600" data-test="my-sends-empty">
                <flux:icon.envelope class="size-10 text-zinc-400" />
                <flux:text>{{ __('You have not sent your CV by email yet. Open a CV and choose “Send by email”.') }}</flux:text>
                <flux:button size="sm" :href="route('resumes.index')" wire:navigate>{{ __('My CVs') }}</flux:button>
            </div>
        @endforelse
        <div>{{ $this->sends->links() }}</div>
    @endif
</section>
