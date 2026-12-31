<?php

use App\Enums\PostCategory;
use App\Enums\ResumeSectionType;
use App\Enums\WorkMode;
use App\Messaging\MessageRefused;
use App\Messaging\Messenger;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Resume;
use App\Resumes\ResumeRenderer;
use App\Support\TextSearch;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Căutarea de candidați pentru companii verificate (docs/PLAN.md §14A). Apar doar CV-urile publicate ale persoanelor
 * care au ales „Companiile îmi pot găsi CV-ul”, cu datele filtrate după setările lor de confidențialitate.
 */
new #[Title('Find candidates')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $q = '';

    #[Url(except: '')]
    public string $city = '';

    #[Url(except: '')]
    public string $category = '';

    #[Url(except: '')]
    public string $mode = '';

    #[Locked]
    public ?int $contactId = null;

    public string $contactBody = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['q', 'city', 'category', 'mode'], true)) {
            $this->resetPage();
        }
    }

    #[Computed]
    public function company(): ?Company
    {
        return auth()->user()->company();
    }

    /**
     * @return LengthAwarePaginator<int, Resume>
     */
    #[Computed]
    public function resumes(): LengthAwarePaginator
    {
        abort_unless($this->company?->isVerified() ?? false, 403);

        $q = mb_substr(trim($this->q), 0, 100);
        $city = mb_substr(trim($this->city), 0, 100);

        return Resume::query()
            ->findableByCompanies()
            ->whereNotIn('user_id', Conversation::query()->where('company_id', $this->company->id)->whereNotNull('blocked_at')->select('user_id'))
            ->when($q !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereHas('personal', fn ($query) => TextSearch::apply($query, ['headline'], $q))
                ->orWhereHas('sections', fn ($query) => $query->where('is_visible', true)
                    ->whereHas('items', fn ($query) => TextSearch::apply($query, ['title', 'subtitle', 'description'], $q)))))
            ->when($city !== '', fn ($query) => $query->whereHas('personal', fn ($query) => TextSearch::apply($query, ['city', 'country'], $city)))
            ->when(PostCategory::tryFrom($this->category), fn ($query, $category) => $query->where('category', $category->value))
            ->when(WorkMode::tryFrom($this->mode), fn ($query, $mode) => $query->whereHas('personal', fn ($query) => $query->whereJsonContains('work_modes', $mode->value)))
            ->with(['user', 'personal', 'sections.items'])
            ->latest('updated_at')
            ->latest('id')
            ->paginate(12);
    }

    /**
     * Rezumatul arătat pe card: doar ce ar vedea orice vizitator al CV-ului.
     *
     * @return array{name: string, headline: string, place: string, skills: list<string>, languages: list<string>, modes: list<string>, url: string}
     */
    public function card(Resume $resume): array
    {
        $locale = $resume->publicLocale(app()->getLocale());
        $cv = app(ResumeRenderer::class)->viewModel($resume, $locale, privacy: $resume->privacySettings());
        $titles = fn (array $types, int $limit): array => collect($cv->sections)
            ->whereIn('type', $types)
            ->flatMap(fn (array $section) => array_column($section['items'], 'title'))
            ->filter()->unique()->take($limit)->values()->all();

        return [
            'name' => $cv->name !== '' ? $cv->name : __('Candidate'),
            'headline' => $cv->headline,
            'place' => collect([$resume->personal?->city, $resume->personal?->country])->filter()->implode(', '),
            'skills' => $titles([ResumeSectionType::DigitalSkills->value, ResumeSectionType::Skills->value], 8),
            'languages' => $titles([ResumeSectionType::Languages->value], 5),
            'modes' => array_map(fn (string $mode) => WorkMode::from($mode)->label(), WorkMode::sort($resume->personal->work_modes ?? [])),
            'url' => route('resumes.public', [
                'locale' => $locale,
                'slug' => $resume->slug,
                'utm_source' => 'platform',
                'utm_medium' => 'candidates',
                'utm_campaign' => $this->company->slug,
            ]),
        ];
    }

    public function openContact(int $id): void
    {
        abort_unless($this->company?->isVerified() ?? false, 403);

        $this->contactId = Resume::query()->findableByCompanies()->findOrFail($id)->id;
        $this->reset('contactBody');
        $this->resetErrorBag();
        Flux::modal('contact-candidate')->show();
    }

    public function sendMessage(Messenger $messenger): void
    {
        abort_unless($this->company?->isVerified() ?? false, 403);
        $resume = Resume::query()->findableByCompanies()->with('user')->findOrFail((int) $this->contactId);
        $this->validate(['contactBody' => ['required', 'string', 'max:'.config('messaging.max_length')]], [], ['contactBody' => __('Message')]);

        try {
            $message = $messenger->toCandidate(auth()->user(), $this->company, $resume->user, $this->contactBody);
        } catch (MessageRefused $e) {
            $this->addError('contactBody', $e->getMessage());

            return;
        }

        $this->redirectRoute('messages.show', $message->conversation_id, navigate: true);
    }
}; ?>

<section class="flex w-full max-w-5xl flex-col gap-6" data-test="candidates-page">
    <div>
        <flux:heading size="xl" level="1">{{ __('Find candidates') }}</flux:heading>
        <flux:subheading>{{ __('People who agreed that companies can find their CV. Contact details stay hidden unless the person shows them.') }}</flux:subheading>
    </div>

    @if (! $this->company?->isVerified())
        <flux:callout icon="shield-check" color="amber" data-test="candidates-unverified">
            <flux:callout.heading>{{ __('Available after verification') }}</flux:callout.heading>
            <flux:callout.text>{{ __('To protect candidates, only verified companies can search CVs. Complete the company profile; an administrator will check it.') }}</flux:callout.text>
            <x-slot name="actions">
                <flux:button size="sm" :href="route('company.profile')" wire:navigate>{{ __('Company profile') }}</flux:button>
            </x-slot>
        </flux:callout>
    @else
        <div class="grid gap-4 rounded-xl border border-zinc-200 p-4 sm:grid-cols-2 lg:grid-cols-4 dark:border-zinc-700" data-test="candidates-filters">
            <flux:input type="search" wire:model.live.debounce.400ms="q" maxlength="100" icon="magnifying-glass" :label="__('Keywords')" :placeholder="__('Profession, skill, employer')" data-test="candidates-q" />
            <flux:input wire:model.live.debounce.400ms="city" maxlength="100" :label="__('City or country')" data-test="candidates-city" />
            <flux:select wire:model.live="category" :label="__('Category')" data-test="candidates-category">
                <flux:select.option value="">{{ __('Any category') }}</flux:select.option>
                @foreach (PostCategory::cases() as $option)
                    <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live="mode" :label="__('Work mode')" data-test="candidates-mode">
                <flux:select.option value="">{{ __('Any work mode') }}</flux:select.option>
                @foreach (WorkMode::cases() as $option)
                    <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <div class="flex flex-col gap-3" data-test="candidates-list">
            @forelse ($this->resumes as $resume)
                @php($card = $this->card($resume))
                <article class="flex flex-col gap-3 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700" wire:key="candidate-{{ $resume->id }}" data-test="candidate-card">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div class="min-w-0">
                            <flux:heading>{{ $card['name'] }}</flux:heading>
                            @if ($card['headline'] !== '')
                                <flux:text>{{ $card['headline'] }}</flux:text>
                            @endif
                            <flux:text size="sm">{{ collect([$card['place'], $resume->category?->label(), implode(', ', $card['modes'])])->filter()->implode(' · ') }}</flux:text>
                        </div>
                        <div class="flex shrink-0 flex-wrap gap-2">
                            <flux:button size="sm" icon="document-text" :href="$card['url']" target="_blank" data-test="candidate-cv">{{ __('Open the CV') }}</flux:button>
                            <flux:button size="sm" variant="primary" icon="chat-bubble-left-right" wire:click="openContact({{ $resume->id }})" data-test="candidate-contact">{{ __('Write to the candidate') }}</flux:button>
                        </div>
                    </div>
                    @if ($card['skills'] !== [])
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($card['skills'] as $skill)
                                <flux:badge size="sm">{{ $skill }}</flux:badge>
                            @endforeach
                        </div>
                    @endif
                    @if ($card['languages'] !== [])
                        <flux:text size="sm">{{ __('Languages') }}: {{ implode(', ', $card['languages']) }}</flux:text>
                    @endif
                </article>
            @empty
                <div class="flex flex-col items-center gap-3 rounded-xl border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-600" data-test="candidates-empty">
                    <flux:icon.users class="size-10 text-zinc-400" />
                    <flux:text>{{ __('No candidates match your search.') }}</flux:text>
                </div>
            @endforelse
        </div>

        <div>{{ $this->resumes->links() }}</div>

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
    @endif
</section>
