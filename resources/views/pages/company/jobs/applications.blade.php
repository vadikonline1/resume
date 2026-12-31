<?php

use App\Ai\AiAccessResolver;
use App\Ai\AiSource;
use App\Ai\AiUnavailable;
use App\Ai\CandidatePrompt;
use App\Applications\ApplicationTimeline;
use App\Enums\ApplicationStatus;
use App\Jobs\EvaluateJobApplication;
use App\Messaging\MessageRefused;
use App\Messaging\Messenger;
use App\Models\ApplicationEvent;
use App\Models\JobApplication;
use App\Models\JobPost;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Applications')] class extends Component {
    public JobPost $job;

    /** Criteriile companiei pentru evaluarea AI (docs/PLAN.md §13A), ca text din formular. */
    public array $criteria = ['min_years' => '', 'languages' => '', 'city' => '', 'schedule' => '', 'notes' => ''];

    /** Pornit după „Evaluează”: pagina se reîmprospătează până se termină evaluările, dar cel mult trei minute. */
    public bool $evaluating = false;

    public bool $evaluatingForce = false;

    /** @var list<int> candidaturile nevăzute până la deschiderea paginii */
    #[Locked]
    public array $newIds = [];

    #[Url(except: '')]
    public string $status = '';

    #[Locked]
    public ?int $contactId = null;

    public string $contactBody = '';

    public int $evaluatingUntil = 0;

    public function mount(JobPost $job): void
    {
        $this->authorize('view', $job);

        $this->job = $job;
        $this->criteria = [
            'min_years' => (string) ($job->ai_criteria['min_years'] ?? ''),
            'languages' => implode(', ', (array) ($job->ai_criteria['languages'] ?? [])),
            'city' => (string) ($job->ai_criteria['city'] ?? ''),
            'schedule' => (string) ($job->ai_criteria['schedule'] ?? ''),
            'notes' => (string) ($job->ai_criteria['notes'] ?? ''),
        ];

        // Reținem ce era nou înainte să marcăm lista ca văzută, ca insigna „Nou” să rămână pe această afișare.
        $fresh = JobApplication::query()->active()->where('job_post_id', $job->id)->whereNull('seen_at');
        $this->newIds = $fresh->pluck('id')->all();
        if (auth()->user()->isCompany()) {
            $fresh->update(['seen_at' => now()]);
        }
    }

    public function openContact(int $id): void
    {
        $this->contactId = $this->findApplication($id)->id;
        $this->reset('contactBody');
        $this->resetErrorBag();
        Flux::modal('contact-candidate')->show();
    }

    public function sendMessage(Messenger $messenger): void
    {
        $application = $this->findApplication((int) $this->contactId);
        $this->validate(['contactBody' => ['required', 'string', 'max:'.config('messaging.max_length')]], [], ['contactBody' => __('Message')]);

        try {
            $message = $messenger->toCandidate(auth()->user(), $this->job->company, $application->user, $this->contactBody, $application);
        } catch (MessageRefused $e) {
            $this->addError('contactBody', $e->getMessage());

            return;
        }

        $this->redirectRoute('messages.show', $message->conversation_id, navigate: true);
    }

    /**
     * Candidatura activă de la acest anunț, doar dacă utilizatorul o poate gestiona.
     */
    private function findApplication(int $id): JobApplication
    {
        $application = JobApplication::query()->active()->where('job_post_id', $this->job->id)->findOrFail($id);
        $this->authorize('manage', $application);

        return $application;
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
            ->active()
            ->with(['user', 'resume', 'events', 'evaluation'])
            ->withCount(['events as opens_count' => fn ($query) => $query->where('type', ApplicationEvent::TYPE_OPENED)])
            ->when(ApplicationStatus::tryFrom($this->status), fn ($query, $status) => $query->where('status', $status->value))
            ->latest('id')
            ->get();
    }

    /**
     * Candidaturile fără evaluare AI încă.
     */
    #[Computed]
    public function pendingCount(): int
    {
        return JobApplication::query()->active()->where('job_post_id', $this->job->id)->whereDoesntHave('evaluation')->count();
    }

    /**
     * Ce AI folosește utilizatorul acum, sau de ce nu poate evalua.
     *
     * @return array{source: ?AiSource, remaining: ?int, error: ?string}
     */
    #[Computed]
    public function aiAccess(): array
    {
        try {
            $access = app(AiAccessResolver::class)->resolve(auth()->user());

            return ['source' => $access->source, 'remaining' => $access->remaining, 'error' => null];
        } catch (AiUnavailable $e) {
            return ['source' => null, 'remaining' => null, 'error' => $e->getMessage()];
        }
    }

    public function saveCriteria(): void
    {
        $this->authorize('update', $this->job);

        // Câmpul gol înseamnă „nespecificat”, nu „0 ani”.
        if ($this->criteria['min_years'] === '') {
            $this->criteria['min_years'] = null;
        }

        $this->validate([
            'criteria.min_years' => ['nullable', 'integer', 'min:0', 'max:50'],
            'criteria.languages' => ['nullable', 'string', 'max:200'],
            'criteria.city' => ['nullable', 'string', 'max:120'],
            'criteria.schedule' => ['nullable', 'string', 'max:200'],
            'criteria.notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $languages = collect(explode(',', (string) $this->criteria['languages']))
            ->map(fn (string $language) => trim($language))
            ->filter()
            ->values()
            ->all();

        $this->job->update(['ai_criteria' => [
            'min_years' => $this->criteria['min_years'] === null ? null : (int) $this->criteria['min_years'],
            'languages' => $languages,
            'city' => trim((string) $this->criteria['city']),
            'schedule' => trim((string) $this->criteria['schedule']),
            'notes' => trim((string) $this->criteria['notes']),
        ]]);

        Flux::toast(variant: 'success', text: __('The criteria were saved.'));
    }

    /**
     * Pune în coadă evaluarea candidaturilor, cu AI-ul celui care cere. Fără $force, doar cele fără evaluare.
     * Agentul platformei are plafon: se evaluează doar cât mai rămâne în lună.
     */
    public function evaluate(bool $force = false): void
    {
        $this->authorize('view', $this->job);

        $user = auth()->user();

        try {
            $access = app(AiAccessResolver::class)->resolve($user);
        } catch (AiUnavailable $e) {
            Flux::toast(variant: 'warning', text: $e->getMessage());

            return;
        }

        $ids = JobApplication::query()
            ->active()
            ->where('job_post_id', $this->job->id)
            ->when(! $force, fn ($query) => $query->whereDoesntHave('evaluation'))
            ->latest('id')
            ->pluck('id');

        if ($ids->isEmpty()) {
            Flux::toast(text: __('There is nothing to evaluate.'));

            return;
        }

        $queue = $access->remaining === null ? $ids : $ids->take($access->remaining);

        foreach ($queue as $id) {
            EvaluateJobApplication::dispatch($id, $user->id);
        }

        $this->evaluating = true;
        $this->evaluatingForce = $force;
        $this->evaluatingUntil = now()->addMinutes(3)->timestamp;
        unset($this->applications, $this->pendingCount);

        Flux::toast(variant: 'success', text: trans_choice(':count evaluation is queued.|:count evaluations are queued.', $queue->count(), ['count' => $queue->count()]));

        if ($queue->count() < $ids->count()) {
            Flux::toast(variant: 'warning', text: __('Only :count evaluations are left this month, so the rest wait until next month.', ['count' => $queue->count()]));
        }
    }

    /**
     * Reîmprospătează lista cât durează evaluările; se oprește când nu mai e nimic de așteptat sau după trei minute.
     */
    public function refreshEvaluations(): void
    {
        unset($this->applications, $this->pendingCount);

        if (now()->timestamp >= $this->evaluatingUntil || (! $this->evaluatingForce && $this->pendingCount === 0)) {
            $this->evaluating = false;
        }
    }

    public function setStatus(int $id, string $status): void
    {
        $chosen = ApplicationStatus::tryFrom($status);
        if ($chosen === null || ! in_array($chosen, ApplicationStatus::platformStages(), true)) {
            return;
        }

        $application = $this->findApplication($id);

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

    <div class="flex flex-col gap-4 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700" data-test="ai-panel" @if ($evaluating) wire:poll.5s="refreshEvaluations" @endif>
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <flux:heading>{{ __('AI evaluation') }}</flux:heading>
                <flux:text size="sm">{{ __('AI compares each candidate with your criteria and gives a verdict with a reason. It only recommends; a person decides.') }}</flux:text>
            </div>
            <div class="flex flex-wrap gap-2">
                <flux:button size="sm" variant="primary" icon="sparkles" wire:click="evaluate" :disabled="$this->aiAccess['error'] !== null || $this->pendingCount === 0" data-test="ai-evaluate">{{ __('Evaluate new candidates') }}</flux:button>
                <flux:button size="sm" variant="ghost" icon="arrow-path" wire:click="evaluate(true)" wire:confirm="{{ __('Evaluate all candidates again? This uses the AI again for each of them.') }}" :disabled="$this->aiAccess['error'] !== null" data-test="ai-reevaluate">{{ __('Evaluate all again') }}</flux:button>
            </div>
        </div>

        @if ($this->aiAccess['error'])
            <flux:callout variant="warning" icon="exclamation-triangle" data-test="ai-error">
                <flux:callout.text>
                    {{ $this->aiAccess['error'] }}
                    <flux:link :href="route('ai.edit')" wire:navigate>{{ __('Open AI settings') }}</flux:link>
                </flux:callout.text>
            </flux:callout>
        @elseif ($this->aiAccess['source'] === AiSource::Platform)
            <flux:text size="sm" data-test="ai-platform-left">{{ __('Platform AI: :count evaluations left this month.', ['count' => $this->aiAccess['remaining']]) }}</flux:text>
        @endif

        <details class="text-sm" data-test="ai-criteria-details">
            <summary class="cursor-pointer text-zinc-600 dark:text-zinc-400">{{ __('Criteria for this posting') }}</summary>
            <div class="mt-3 grid gap-4 sm:grid-cols-2">
                <flux:input type="number" min="0" max="50" wire:model="criteria.min_years" :label="__('Minimum years of experience')" data-test="ai-criteria-years" />
                <flux:input wire:model="criteria.languages" :label="__('Languages, separated by commas')" :placeholder="__('Romanian, English')" data-test="ai-criteria-languages" />
                <flux:input wire:model="criteria.city" :label="__('City or area')" data-test="ai-criteria-city" />
                <flux:input wire:model="criteria.schedule" :label="__('Schedule')" :placeholder="__('Full time, Monday to Friday')" data-test="ai-criteria-schedule" />
                <div class="sm:col-span-2">
                    <flux:textarea wire:model="criteria.notes" :label="__('Other requirements')" rows="3" data-test="ai-criteria-notes" />
                </div>
            </div>
            <div class="mt-3">
                <flux:button size="sm" wire:click="saveCriteria" data-test="ai-criteria-save">{{ __('Save the criteria') }}</flux:button>
            </div>
        </details>
    </div>

    <flux:select wire:model.live="status" size="sm" class="sm:max-w-56" :label="__('Status')" data-test="applications-filter">
        <flux:select.option value="">{{ __('Any status') }}</flux:select.option>
        @foreach (ApplicationStatus::platformStages() as $option)
            <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
        @endforeach
    </flux:select>

    @if ($this->applications->isEmpty())
        <div class="flex flex-col items-center gap-3 rounded-xl border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-600" data-test="applications-empty">
            <flux:icon.users class="size-10 text-zinc-400" />
            <flux:text>{{ $status === '' ? __('No applications for this posting yet.') : __('No applications with this status.') }}</flux:text>
        </div>
    @else
        <div class="flex flex-col gap-3" data-test="applications-list">
            @foreach ($this->applications as $application)
                <div class="flex flex-col gap-3 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700" wire:key="application-{{ $application->id }}" data-test="application-card">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <flux:heading class="truncate">{{ $application->user->name }}</flux:heading>
                                <flux:badge size="sm" :color="$application->status->color()" data-test="application-status-badge">{{ $application->status->label() }}</flux:badge>
                                @if (in_array($application->id, $newIds, true))
                                    <flux:badge size="sm" color="emerald" data-test="application-new">{{ __('New') }}</flux:badge>
                                @endif
                            </div>
                            <flux:text size="sm">{{ __('Applied :date', ['date' => $application->created_at->isoFormat('ll')]) }}</flux:text>
                            <flux:text size="sm" class="mt-1">{{ $application->resume->title ?? __('The candidate deleted this CV.') }}</flux:text>
                            <flux:text size="sm" class="mt-1" data-test="application-opens">
                                {{ $application->opens_count > 0 ? trans_choice('CV opened :count time|CV opened :count times', $application->opens_count) : __('CV not opened yet') }}
                            </flux:text>
                        </div>

                        <flux:select size="sm" class="sm:w-48" :label="__('Status')" wire:key="status-{{ $application->id }}-{{ $application->status->value }}" wire:change="setStatus({{ $application->id }}, $event.target.value)" data-test="application-status">
                            @foreach (ApplicationStatus::platformStages() as $option)
                                <flux:select.option :value="$option->value" :selected="$option === $application->status">{{ $option->label() }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        @can('viewResume', $application)
                            <flux:button size="sm" variant="primary" icon="document-text" :href="route('company.applications.cv', $application)" data-test="application-cv-link">{{ __('Open the CV') }}</flux:button>
                            <flux:button size="sm" icon="arrow-down-tray" :href="route('company.applications.pdf', $application)" data-test="application-cv-download">{{ __('Download PDF') }}</flux:button>
                        @endcan
                        @can('manage', $application)
                            <flux:button size="sm" icon="chat-bubble-left-right" wire:click="openContact({{ $application->id }})" data-test="application-contact">{{ __('Write to the candidate') }}</flux:button>
                        @endcan
                    </div>

                    @if (filled($application->message))
                        <blockquote class="border-s-4 border-zinc-200 ps-3 text-sm whitespace-pre-line text-zinc-700 dark:border-zinc-600 dark:text-zinc-300" data-test="application-message">{{ $application->message }}</blockquote>
                    @endif

                    @php($evaluation = $application->evaluation)
                    @if ($evaluation)
                        <div class="flex flex-col gap-2 rounded-lg bg-zinc-50 p-4 dark:bg-zinc-800/50" data-test="application-evaluation">
                            <div class="flex flex-wrap items-center gap-2">
                                <flux:badge size="sm" :color="$evaluation->verdict->color()" data-test="application-verdict">{{ $evaluation->verdict->label() }}</flux:badge>
                                <flux:text size="sm">{{ __('Match :score%', ['score' => $evaluation->score]) }}</flux:text>
                                @if ($evaluation->criteria_hash !== CandidatePrompt::criteriaHash($job))
                                    <flux:badge size="sm" color="zinc" data-test="application-evaluation-stale">{{ __('Criteria changed since') }}</flux:badge>
                                @endif
                            </div>
                            <flux:text size="sm">{{ $evaluation->reason }}</flux:text>
                            @if (! empty($evaluation->checks))
                                <details class="text-sm" data-test="application-checks">
                                    <summary class="cursor-pointer text-zinc-600 dark:text-zinc-400">{{ __('Criteria check') }}</summary>
                                    <ul class="mt-2 space-y-1">
                                        @foreach ($evaluation->checks as $check)
                                            @php($statusLabel = match ($check['status']) { 'met' => __('Met'), 'unmet' => __('Not met'), default => __('Unknown') })
                                            <li><span class="font-medium">{{ $check['criterion'] }}</span> · {{ $statusLabel }}@if ($check['note'] !== '') : {{ $check['note'] }}@endif</li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                            <flux:text size="xs">{{ __('AI recommendation from :date. Check the CV before you decide.', ['date' => $evaluation->evaluated_at->isoFormat('ll')]) }}</flux:text>
                        </div>
                    @else
                        <flux:text size="sm" data-test="application-not-evaluated">{{ __('Not evaluated by AI yet.') }}</flux:text>
                    @endif

                    <details class="text-sm" data-test="application-timeline-details">
                        <summary class="cursor-pointer text-zinc-600 dark:text-zinc-400">{{ __('Application timeline') }}</summary>
                        <div class="mt-2">@include('partials.application-timeline', ['events' => $application->events, 'forCompany' => true])</div>
                    </details>
                </div>
            @endforeach
        </div>
    @endif

    <flux:modal name="contact-candidate" class="w-full max-w-lg">
        <form wire:submit="sendMessage" class="flex flex-col gap-4" data-test="contact-form">
            <flux:heading size="lg">{{ __('Write to the candidate') }}</flux:heading>
            <flux:text>{{ __('The candidate gets your message by email and answers on the platform.') }}</flux:text>
            <flux:textarea wire:model="contactBody" :label="__('Message')" rows="6" maxlength="{{ config('messaging.max_length') }}" required data-test="contact-body" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" icon="paper-airplane" data-test="contact-submit">{{ __('Send message') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
