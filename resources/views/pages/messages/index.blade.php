<?php

use App\Messaging\MessageRefused;
use App\Messaging\Messenger;
use App\Models\Conversation;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Conversațiile companie–candidat (docs/PLAN.md §14A): lista și conversația deschisă, la fel pentru ambele părți.
 */
new #[Title('Messages')] class extends Component {
    use WithPagination;

    #[Locked]
    public ?int $conversationId = null;

    public string $body = '';

    public function mount(?Conversation $conversation = null): void
    {
        if ($conversation?->exists) {
            $this->authorize('view', $conversation);
            $this->conversationId = $conversation->id;
            $this->markRead();
        }
    }

    #[Computed]
    public function conversation(): ?Conversation
    {
        if ($this->conversationId === null) {
            return null;
        }

        $conversation = Conversation::query()
            ->with(['company', 'candidate', 'messages.sender', 'messages.application.job' => fn ($query) => $query->withTrashed()])
            ->findOrFail($this->conversationId);
        $this->authorize('view', $conversation);

        return $conversation;
    }

    /**
     * @return LengthAwarePaginator<int, Conversation>
     */
    #[Computed]
    public function conversations(): LengthAwarePaginator
    {
        $fromCompany = ! auth()->user()->isCompany();

        return Conversation::query()
            ->forUser(auth()->user())
            ->with(['company', 'candidate', 'latestMessage'])
            ->withCount(['messages as unread_count' => fn ($query) => $query->where('from_company', $fromCompany)->whereNull('read_at')])
            ->latest('last_message_at')
            ->paginate(20);
    }

    /**
     * Apelat și de reîmprospătarea periodică: mesajele care apar pe ecran sunt citite.
     */
    public function markRead(): void
    {
        $this->conversation?->messages()
            ->where('from_company', ! auth()->user()->isCompany())
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        unset($this->conversation, $this->conversations);
    }

    public function send(Messenger $messenger): void
    {
        abort_if($this->conversation === null, 404);
        $this->validate(['body' => ['required', 'string', 'max:'.config('messaging.max_length')]], [], ['body' => __('Message')]);

        try {
            $messenger->reply(auth()->user(), $this->conversation, $this->body);
        } catch (MessageRefused $e) {
            $this->addError('body', $e->getMessage());

            return;
        }

        $this->reset('body');
        unset($this->conversation, $this->conversations);
    }

    public function toggleBlock(): void
    {
        $conversation = $this->conversation;
        abort_if($conversation === null, 404);
        $this->authorize('block', $conversation);

        $conversation->update(['blocked_at' => $conversation->isBlocked() ? null : now()]);
        unset($this->conversation);

        Flux::toast(text: $conversation->isBlocked() ? __('The company can no longer write to you.') : __('The company can write to you again.'));
    }
}; ?>

@php
    $isCompany = auth()->user()->isCompany();
    $current = $this->conversation;
    $nameOf = fn (Conversation $conversation) => $isCompany ? ($conversation->candidate->name ?? __('Deleted account')) : $conversation->company->name;
@endphp

<section class="flex w-full max-w-6xl flex-col gap-6" data-test="messages-page">
    <div>
        <flux:heading size="xl" level="1">{{ __('Messages') }}</flux:heading>
        <flux:subheading>{{ $isCompany ? __('Your conversations with candidates. Every member of the company sees them.') : __('Companies that wrote to you. They do not see your email address here.') }}</flux:subheading>
    </div>

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-[20rem_minmax(0,1fr)]">
        <nav @class(['min-w-0 flex-col gap-2', 'hidden lg:flex' => $current, 'flex' => ! $current]) aria-label="{{ __('Conversations') }}" data-test="conversation-list">
            @forelse ($this->conversations as $item)
                <a href="{{ route('messages.show', $item) }}" wire:navigate wire:key="conversation-{{ $item->id }}" @if ($current?->is($item)) aria-current="page" @endif data-test="conversation-link"
                    @class(['block rounded-xl border p-4 transition', 'border-zinc-900 bg-zinc-50 dark:border-white dark:bg-zinc-700/40' => $current?->is($item), 'border-zinc-200 hover:border-zinc-400 dark:border-zinc-700 dark:hover:border-zinc-500' => ! $current?->is($item)])>
                    <span class="flex items-center justify-between gap-2">
                        <span class="truncate text-sm font-medium text-zinc-900 dark:text-white">{{ $nameOf($item) }}</span>
                        @if ($item->unread_count)
                            <flux:badge size="sm" color="emerald" data-test="conversation-unread">{{ $item->unread_count }}</flux:badge>
                        @endif
                    </span>
                    <span class="mt-1 block truncate text-sm text-zinc-600 dark:text-zinc-400">{{ $item->latestMessage?->body }}</span>
                    <span class="mt-1 block text-xs text-zinc-500 dark:text-zinc-400">{{ $item->last_message_at?->diffForHumans() }}</span>
                </a>
            @empty
                <div class="flex flex-col items-center gap-3 rounded-xl border border-dashed border-zinc-300 p-8 text-center dark:border-zinc-600" data-test="conversations-empty">
                    <flux:icon.chat-bubble-left-right class="size-10 text-zinc-400" />
                    <flux:text>{{ $isCompany ? __('No conversations yet. Write to a candidate from the applications or from “Find candidates”.') : __('No messages yet. Companies can write to you after you apply or if you let them find your CV.') }}</flux:text>
                </div>
            @endforelse
            {{ $this->conversations->links() }}
        </nav>

        @if ($current)
            <div class="flex min-w-0 flex-col rounded-xl border border-zinc-200 dark:border-zinc-700" wire:poll.30s.visible="markRead" data-test="conversation">
                <header class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-200 p-4 dark:border-zinc-700">
                    <div class="flex min-w-0 items-center gap-2">
                        <flux:button size="sm" variant="ghost" icon="arrow-left" class="lg:hidden" :href="route('messages.index')" wire:navigate :aria-label="__('All conversations')" />
                        <flux:heading class="truncate">{{ $nameOf($current) }}</flux:heading>
                        @if (! $isCompany && $current->company->isVerified())
                            <flux:badge size="sm" color="green" icon="check-badge">{{ __('Verified') }}</flux:badge>
                        @endif
                    </div>
                    @can('block', $current)
                        <flux:button size="sm" variant="ghost" :icon="$current->isBlocked() ? 'check' : 'no-symbol'" wire:click="toggleBlock" data-test="conversation-block">{{ $current->isBlocked() ? __('Unblock company') : __('Block company') }}</flux:button>
                    @endcan
                </header>

                <ol class="flex max-h-[55vh] flex-col gap-3 overflow-y-auto p-4" x-data x-init="$el.scrollTop = $el.scrollHeight" tabindex="0" aria-label="{{ __('Messages') }}" data-test="message-list">
                    @foreach ($current->messages as $message)
                        @php($mine = $message->from_company === $isCompany)
                        <li wire:key="message-{{ $message->id }}" @class(['flex max-w-[85%] flex-col gap-1', 'items-end self-end' => $mine, 'items-start self-start' => ! $mine]) data-test="message">
                            @if ($message->application?->job)
                                <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('About: :job', ['job' => $message->application->job->text('title', app()->getLocale())]) }}</span>
                            @endif
                            <p @class(['whitespace-pre-line break-words rounded-2xl px-4 py-2 text-sm leading-6 [overflow-wrap:anywhere]', 'bg-zinc-900 text-white dark:bg-white dark:text-zinc-900' => $mine, 'bg-zinc-100 text-zinc-900 dark:bg-zinc-700 dark:text-white' => ! $mine])>{{ $message->body }}</p>
                            <span class="text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $message->from_company ? ($message->sender->name ?? $current->company->name).' · ' : '' }}{{ $message->created_at->translatedFormat('d M Y, H:i') }}@if ($mine && $message->read_at) · {{ __('Read') }}@endif
                            </span>
                        </li>
                    @endforeach
                </ol>

                @if ($current->isBlocked() || $current->candidate === null)
                    <p class="border-t border-zinc-200 p-4 text-sm text-zinc-600 dark:border-zinc-700 dark:text-zinc-400" data-test="conversation-closed">
                        {{ $isCompany ? __('This candidate does not accept messages from your company.') : __('You blocked this company. Unblock it to write again.') }}
                    </p>
                @else
                    <form wire:submit="send" class="flex flex-col gap-3 border-t border-zinc-200 p-4 dark:border-zinc-700" data-test="reply-form">
                        <flux:textarea wire:model="body" :label="__('Your message')" rows="3" maxlength="{{ config('messaging.max_length') }}" required data-test="reply-body" />
                        <div class="flex justify-end">
                            <flux:button type="submit" variant="primary" icon="paper-airplane" data-test="reply-submit">{{ __('Send message') }}</flux:button>
                        </div>
                    </form>
                @endif
            </div>
        @elseif ($this->conversations->isNotEmpty())
            <div class="hidden items-center justify-center rounded-xl border border-dashed border-zinc-300 p-10 lg:flex dark:border-zinc-600">
                <flux:text>{{ __('Choose a conversation.') }}</flux:text>
            </div>
        @endif
    </div>
</section>
