<?php

use App\Models\RecruiterMessage;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Inbox-ul recrutorului: mesajele primite de la persoane prin pagina lui publică.
 */
new #[Title('Messages')] class extends Component {
    use WithPagination;

    public function mount(): void
    {
        abort_unless(auth()->user()?->isRecruiter(), 403);
    }

    #[Computed]
    public function messages()
    {
        return RecruiterMessage::query()
            ->where('recruiter_id', auth()->id())
            ->latest()
            ->paginate(15);
    }

    public function markRead(int $id): void
    {
        RecruiterMessage::query()
            ->where('recruiter_id', auth()->id())
            ->whereKey($id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    public function markAllRead(): void
    {
        RecruiterMessage::query()
            ->where('recruiter_id', auth()->id())
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        Flux::toast(variant: 'success', text: __('All messages are marked as read.'));
    }

    public function delete(int $id): void
    {
        RecruiterMessage::query()
            ->where('recruiter_id', auth()->id())
            ->whereKey($id)
            ->delete();

        Flux::toast(variant: 'success', text: __('Message deleted.'));
    }
};
?>

<div class="mx-auto flex w-full max-w-3xl flex-col gap-6" data-test="recruiter-inbox">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading size="xl" level="1">{{ __('Messages') }}</flux:heading>
            <flux:subheading>{{ __('Messages from people who wrote to you through your recruiter page.') }}</flux:subheading>
        </div>
        <flux:button size="sm" icon="check" wire:click="markAllRead" data-test="recruiter-mark-all">{{ __('Mark all as read') }}</flux:button>
    </div>

    @forelse ($this->messages as $message)
        <article class="flex flex-col gap-3 rounded-xl border p-5 {{ $message->read_at ? 'border-zinc-200 dark:border-zinc-700' : 'border-emerald-300 bg-emerald-50/40 dark:border-emerald-800 dark:bg-emerald-950/30' }}" wire:key="message-{{ $message->id }}" data-test="recruiter-message" data-unread="{{ $message->read_at ? 'false' : 'true' }}">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="min-w-0">
                    <flux:heading class="truncate">{{ $message->sender_name }}</flux:heading>
                    <flux:text size="sm"><a class="underline" href="mailto:{{ $message->sender_email }}">{{ $message->sender_email }}</a> · {{ $message->created_at->format('d.m.Y H:i') }}</flux:text>
                </div>
                @unless ($message->read_at)
                    <flux:badge size="sm" color="emerald">{{ __('New') }}</flux:badge>
                @endunless
            </div>

            <p class="whitespace-pre-line text-sm leading-6">{{ $message->body }}</p>

            <div class="flex flex-wrap gap-2">
                <flux:button size="sm" :href="'mailto:'.$message->sender_email" icon="envelope">{{ __('Reply by email') }}</flux:button>
                @unless ($message->read_at)
                    <flux:button size="sm" variant="ghost" icon="check" wire:click="markRead({{ $message->id }})" data-test="recruiter-mark-read">{{ __('Mark as read') }}</flux:button>
                @endunless
                <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $message->id }})" wire:confirm="{{ __('Delete this message?') }}" data-test="recruiter-delete">{{ __('Delete') }}</flux:button>
            </div>
        </article>
    @empty
        <flux:callout icon="inbox" data-test="recruiter-inbox-empty">
            <flux:callout.text>{{ __('No messages yet. Share your recruiter page link so people can write to you.') }}</flux:callout.text>
        </flux:callout>
    @endforelse

    {{ $this->messages->links() }}
</div>
