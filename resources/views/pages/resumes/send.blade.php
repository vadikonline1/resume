<?php

use App\Enums\Locale;
use App\Models\Resume;
use App\Models\ResumeSend;
use App\Models\ResumeView;
use App\Sending\ResumeEmailSender;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Trimiterea CV-ului pe email către companii (docs/PLAN.md §8), cu istoricul trimiterilor pentru acest CV.
 * Fiecare adresă primește un rând în resume_sends; deschiderile se leagă de el prin token (utm_content).
 */
new class extends Component {
    #[Locked]
    public int $resumeId;

    public string $emails = '';

    public string $subject = '';

    public string $message = '';

    public string $locale = '';

    public bool $attachPdf = true;

    /** Limba pentru care s-a calculat ultimul subiect automat (ca să-l putem înlocui la schimbare). */
    public ?string $previousLocale = null;

    public function mount(Resume $resume): void
    {
        $this->authorize('update', $resume);

        $this->resumeId = $resume->id;
        $this->locale = $resume->default_locale;
        $this->previousLocale = $this->locale;
        $this->subject = $this->defaultSubject($resume, $this->locale);
    }

    /**
     * Schimbarea limbii CV-ului schimbă și subiectul, dar doar dacă persoana nu l-a editat deja.
     */
    public function updatedLocale(string $value): void
    {
        $resume = $this->resume;

        if ($this->subject === $this->defaultSubject($resume, $this->previousLocale ?? $resume->default_locale)) {
            $this->subject = $this->defaultSubject($resume, $value);
        }

        $this->previousLocale = $value;
    }

    public function rendering(View $view): void
    {
        $view->title(__('Send by email').' – '.$this->resume->title);
    }

    /**
     * Subiectul propus: Headline-ul CV-ului în limba aleasă (sau în limba implicită, apoi titlul CV-ului).
     */
    private function defaultSubject(Resume $resume, string $locale): string
    {
        $headline = trim((string) $resume->personal?->getTranslation('headline', $locale, false));

        if ($headline === '') {
            $headline = trim((string) $resume->personal?->getTranslation('headline', $resume->default_locale, false));
        }

        return $headline !== '' ? $headline : __('CV: :title', ['title' => $resume->title]);
    }

    #[Computed]
    public function resume(): Resume
    {
        $resume = Resume::query()->findOrFail($this->resumeId);
        $this->authorize('update', $resume);

        return $resume;
    }

    /**
     * Istoricul trimiterilor acestui CV, cu numărul de deschideri și prima deschidere.
     *
     * @return \Illuminate\Support\Collection<int, ResumeSend>
     */
    #[Computed]
    public function sends()
    {
        return ResumeSend::query()
            ->where('resume_id', $this->resumeId)
            ->withCount(['views as opens' => fn ($query) => $query->where('kind', ResumeView::KIND_PAGE)])
            ->withMin(['views as first_opened_at' => fn ($query) => $query->where('kind', ResumeView::KIND_PAGE)], 'viewed_at')
            ->with('events')
            ->latest('id')
            ->limit(50)
            ->get();
    }

    public function send(): void
    {
        $resume = $this->resume;
        $sender = app(ResumeEmailSender::class);
        $user = Auth::user();

        if ($resume->mode() === 'private') {
            $this->addError('resume', __('The CV is private, so visitors cannot open the link. Make it public or link-only first.'));

            return;
        }

        $this->validate([
            'emails' => ['required', 'string', 'max:2000'],
            'subject' => ['required', 'string', 'max:150'],
            'message' => ['nullable', 'string', 'max:2000'],
            'locale' => ['required', Rule::in($resume->enabled_locales)],
            'attachPdf' => ['boolean'],
        ]);

        $parsed = $sender->parseRecipients($this->emails);

        if ($parsed['invalid'] !== []) {
            $this->addError('emails', __('These addresses are not valid: :list', ['list' => implode(', ', $parsed['invalid'])]));

            return;
        }

        $emails = $parsed['valid'];
        $max = (int) config('resumes.send.max_recipients');

        if (count($emails) > $max) {
            $this->addError('emails', __('You can send to at most :max addresses at once.', ['max' => $max]));

            return;
        }

        $remaining = $sender->remainingToday($user);
        if (count($emails) > $remaining) {
            $this->addError('emails', __('Daily limit reached. You can contact :count more addresses in the next 24 hours.', ['count' => $remaining]));

            return;
        }

        $blocked = $sender->blocked($user, $emails);
        if ($blocked !== []) {
            $unsubscribed = array_keys(array_filter($blocked, fn (string $reason) => $reason === ResumeEmailSender::REASON_UNSUBSCRIBED));
            $duplicates = array_keys(array_filter($blocked, fn (string $reason) => $reason === ResumeEmailSender::REASON_DUPLICATE));

            $reasons = [];
            if ($unsubscribed !== []) {
                $reasons[] = __('Unsubscribed: :list', ['list' => implode(', ', $unsubscribed)]);
            }
            if ($duplicates !== []) {
                $reasons[] = __('Already sent in the last :hours hours: :list', ['hours' => config('resumes.send.duplicate_hours'), 'list' => implode(', ', $duplicates)]);
            }

            $this->addError('emails', implode('. ', $reasons).'.');

            return;
        }

        $sender->queue(
            user: $user,
            resume: $resume,
            emails: $emails,
            subject: $this->subject,
            message: $this->message !== '' ? $this->message : null,
            locale: $this->locale,
            attachPdf: $this->attachPdf,
        );

        Flux::toast(variant: 'success', text: trans_choice(':count email queued.|:count emails queued.', count($emails), ['count' => count($emails)]));

        $this->reset('emails', 'message');
        unset($this->sends);
    }
}; ?>

@php
    $resume = $this->resume;
    $remaining = app(ResumeEmailSender::class)->remainingToday(Auth::user());
    $statuses = [
        ResumeSend::STATUS_QUEUED => [__('In queue'), 'zinc'],
        ResumeSend::STATUS_SENT => [__('Sent'), 'green'],
        ResumeSend::STATUS_FAILED => [__('Not sent'), 'red'],
        ResumeSend::STATUS_SUPPRESSED => [__('Not sent'), 'amber'],
    ];
    $errorTexts = [
        'cv_not_public' => __('The CV was made private before sending.'),
        'unsubscribed' => __('The recipient unsubscribed.'),
        'send_failed' => __('The email could not be delivered. Try again later.'),
    ];
@endphp

<div class="flex w-full flex-col gap-6" data-test="send-page">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <flux:breadcrumbs class="mb-1">
                <flux:breadcrumbs.item :href="route('resumes.index')" wire:navigate>{{ __('My CVs') }}</flux:breadcrumbs.item>
                <flux:breadcrumbs.item :href="route('resumes.edit', $resume)" wire:navigate>{{ $resume->title }}</flux:breadcrumbs.item>
            </flux:breadcrumbs>
            <flux:heading size="xl" level="1">{{ __('Send by email') }}</flux:heading>
            <flux:subheading>{{ __('Send the CV to company addresses. Each email has a link to your CV, and you can see who opened it below.') }}</flux:subheading>
        </div>
    </div>

    @if ($resume->mode() === 'private')
        <flux:callout variant="warning" icon="lock-closed" data-test="send-private">
            <flux:callout.text>
                {{ __('This CV is private, so the link in the email would not open.') }}
                <flux:link :href="route('resumes.privacy', $resume)" wire:navigate>{{ __('Change the privacy settings') }}</flux:link>
            </flux:callout.text>
        </flux:callout>
    @endif

    @error('resume')
        <flux:callout variant="danger" icon="exclamation-triangle" data-test="send-error">
            <flux:callout.text>{{ $message }}</flux:callout.text>
        </flux:callout>
    @enderror

    <form wire:submit="send" class="flex flex-col gap-4 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700" data-test="send-form">
        <flux:textarea
            wire:model="emails"
            :label="__('Company email addresses')"
            :description="__('Separate several addresses with commas or new lines. Up to :max at once. You can contact :count more in the next 24 hours.', ['max' => config('resumes.send.max_recipients'), 'count' => $remaining])"
            rows="3"
            data-test="send-emails"
        />
        <flux:input wire:model="subject" :label="__('Subject')" maxlength="150" required data-test="send-subject" />
        <flux:textarea wire:model="message" :label="__('Message (optional)')" rows="5" maxlength="2000" data-test="send-message" />

        <div class="grid gap-4 sm:grid-cols-2">
            <flux:select wire:model="locale" :label="__('CV language')" data-test="send-locale">
                @foreach ($resume->enabled_locales as $code)
                    <flux:select.option :value="$code">{{ Locale::from($code)->nativeName() }}</flux:select.option>
                @endforeach
            </flux:select>
            <div class="flex items-end">
                <flux:checkbox wire:model="attachPdf" :label="__('Attach the CV as a PDF')" data-test="send-attach" />
            </div>
        </div>

        <div>
            <flux:button type="submit" variant="primary" icon="paper-airplane" data-test="send-submit">{{ __('Send') }}</flux:button>
        </div>
    </form>

    <section class="flex flex-col gap-3" data-test="send-history">
        <flux:heading>{{ __('Sent emails') }}</flux:heading>

        @if ($this->sends->isEmpty())
            <flux:text data-test="send-history-empty">{{ __('Nothing sent yet for this CV.') }}</flux:text>
        @else
            <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
                <table class="w-full min-w-[32rem] text-start text-sm">
                    <thead class="bg-zinc-50 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                        <tr>
                            <th class="px-3 py-2 text-start font-medium">{{ __('Recipient') }}</th>
                            <th class="px-3 py-2 text-start font-medium">{{ __('Date') }}</th>
                            <th class="px-3 py-2 text-start font-medium">{{ __('Status') }}</th>
                            <th class="px-3 py-2 text-start font-medium">{{ __('Reply') }}</th>
                            <th class="px-3 py-2 text-start font-medium">{{ __('First opened') }}</th>
                            <th class="px-3 py-2 text-end font-medium">{{ __('Opens') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                        @foreach ($this->sends as $send)
                            <tr wire:key="send-{{ $send->id }}" data-test="send-row">
                                <td class="px-3 py-2 break-all">
                                    {{ $send->recipient_email }}
                                    <details class="mt-1 text-sm font-normal" data-test="send-timeline-details">
                                        <summary class="cursor-pointer text-zinc-600 dark:text-zinc-400">{{ __('Application timeline') }}</summary>
                                        <div class="mt-2">@include('partials.application-timeline', ['events' => $send->events])</div>
                                    </details>
                                </td>
                                <td class="px-3 py-2 whitespace-nowrap">{{ $send->created_at->translatedFormat('d M Y, H:i') }}</td>
                                <td class="px-3 py-2">
                                    <flux:badge size="sm" :color="$statuses[$send->status][1]">{{ $statuses[$send->status][0] }}</flux:badge>
                                    @if ($send->error && isset($errorTexts[$send->error]))
                                        <div class="mt-1 text-xs text-zinc-500">{{ $errorTexts[$send->error] }}</div>
                                    @endif
                                </td>
                                <td class="px-3 py-2" data-test="send-reply">
                                    @if ($send->response)
                                        <flux:badge size="sm" :color="$send->response->color()">{{ $send->response->label() }}</flux:badge>
                                    @elseif ($send->status === ResumeSend::STATUS_SENT)
                                        <span class="text-zinc-500">{{ __('Awaiting reply') }}</span>
                                    @else
                                        <span class="text-zinc-400">—</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2 whitespace-nowrap">
                                    {{ $send->first_opened_at ? \Carbon\CarbonImmutable::parse($send->first_opened_at)->translatedFormat('d M Y, H:i') : '—' }}
                                </td>
                                <td class="px-3 py-2 text-end tabular-nums" data-test="send-opens">{{ $send->opens }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
