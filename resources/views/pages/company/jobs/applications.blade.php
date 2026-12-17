<?php

use App\Applications\ApplicationTimeline;
use App\Enums\ApplicationStatus;
use App\Models\ApplicationEvent;
use App\Models\JobApplication;
use App\Models\JobPost;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Applications')] class extends Component {
    public JobPost $job;

    public function mount(JobPost $job): void
    {
        $this->authorize('view', $job);

        $this->job = $job;
    }

    /**
     * Candidaturile la acest anunț, cele mai noi primele, cu cronologia și numărul de deschideri ale CV-ului.
     *
     * @return Collection<int, JobApplication>
     */
    #[Computed]
    public function applications(): Collection
    {
        return JobApplication::query()
            ->where('job_post_id', $this->job->id)
            ->with(['user:id,name', 'resume', 'events'])
            ->withCount(['events as opens_count' => fn ($query) => $query->where('type', ApplicationEvent::TYPE_OPENED)])
            ->latest('id')
            ->get();
    }

    /**
     * Linkul CV-ului dat companiei: utm_company identifică firma, utm_content candidatura (docs/PLAN.md §8, §10).
     * Null dacă CV-ul e privat, fiindcă atunci companiile nu îl pot deschide.
     */
    public function cvUrl(JobApplication $application): ?string
    {
        $resume = $application->resume;
        if ($resume === null || $resume->mode() === 'private') {
            return null;
        }

        return route('resumes.public', [
            'locale' => $resume->default_locale,
            'slug' => $resume->slug,
            'utm_source' => 'platform',
            'utm_medium' => 'job',
            'utm_campaign' => 'job-'.$this->job->id,
            'utm_company' => $this->job->company->slug,
            'utm_content' => $application->tracking_token,
        ]);
    }

    public function setStatus(int $id, string $status): void
    {
        $chosen = ApplicationStatus::tryFrom($status);
        if ($chosen === null || ! in_array($chosen, ApplicationStatus::chosenByCompany(), true)) {
            return;
        }

        $application = JobApplication::query()->where('job_post_id', $this->job->id)->findOrFail($id);

        app(ApplicationTimeline::class)->platformStatusChanged($application, $chosen, $this->job->company->name);
        unset($this->applications);

        Flux::toast(text: __('The status was updated.'));
    }
}; ?>

<section class="flex w-full max-w-5xl flex-col gap-6" data-test="applications-page">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading size="xl" level="1">{{ __('Applications for :job', ['job' => $job->text('title', app()->getLocale())]) }}</flux:heading>
            <flux:subheading>{{ __('Candidates who applied with their CV on the platform.') }}</flux:subheading>
        </div>
        <flux:button variant="ghost" icon="arrow-left" :href="route('company.jobs')" wire:navigate>{{ __('Job postings') }}</flux:button>
    </div>

    @if ($this->applications->isEmpty())
        <div class="flex flex-col items-center gap-3 rounded-xl border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-600" data-test="applications-empty">
            <flux:icon.users class="size-10 text-zinc-400" />
            <flux:text>{{ __('No applications for this posting yet.') }}</flux:text>
        </div>
    @else
        <div class="flex flex-col gap-3" data-test="applications-list">
            @foreach ($this->applications as $application)
                <div class="flex flex-col gap-3 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700" wire:key="application-{{ $application->id }}" data-test="application-card">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div class="min-w-0">
                            <flux:heading class="truncate">{{ $application->user->name }}</flux:heading>
                            <flux:text size="sm">{{ __('Applied :date', ['date' => $application->created_at->isoFormat('ll')]) }}</flux:text>
                            @if ($application->resume)
                                <flux:text size="sm" class="mt-1">
                                    {{ $application->resume->title }}
                                    @if ($url = $this->cvUrl($application))
                                        · <flux:link href="{{ $url }}" target="_blank" data-test="application-cv-link">{{ __('Open the CV') }}</flux:link>
                                    @endif
                                </flux:text>
                                @if (! $this->cvUrl($application))
                                    <flux:text size="sm" class="text-amber-700 dark:text-amber-400" data-test="application-cv-private">{{ __('The CV is private, so companies cannot open it.') }}</flux:text>
                                @endif
                            @endif
                            <flux:text size="sm" class="mt-1" data-test="application-opens">
                                {{ $application->opens_count > 0 ? __('CV opened :count times', ['count' => $application->opens_count]) : __('CV not opened yet') }}
                            </flux:text>
                        </div>

                        <flux:select size="sm" class="sm:w-48" :label="__('Status')" :value="$application->status->value" wire:change="setStatus({{ $application->id }}, $event.target.value)" data-test="application-status">
                            @foreach (ApplicationStatus::chosenByCompany() as $option)
                                <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </div>

                    @if (filled($application->message))
                        <blockquote class="border-s-4 border-zinc-200 ps-3 text-sm whitespace-pre-line text-zinc-700 dark:border-zinc-600 dark:text-zinc-300" data-test="application-message">{{ $application->message }}</blockquote>
                    @endif

                    <details class="text-sm" data-test="application-timeline-details">
                        <summary class="cursor-pointer text-zinc-600 dark:text-zinc-400">{{ __('Application timeline') }}</summary>
                        <div class="mt-2">@include('partials.application-timeline', ['events' => $application->events])</div>
                    </details>
                </div>
            @endforeach
        </div>
    @endif
</section>
